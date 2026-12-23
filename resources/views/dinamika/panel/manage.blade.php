@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3><i class="bi bi-calendar-check"></i> Dinamika izvođenja</h3>
            <p class="text-muted mb-0">
                Projekat: <strong>{{ $project->name }}</strong>
                @if($project->zavodni_broj)
                | Zavodni broj: {{ $project->zavodni_broj }}
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @if(\App\Support\UserRoleAccess::canPreparePredmer(auth()->user()))
            <a href="{{ route('dinamika.predmer-prepare', $project) }}"
                class="btn btn-sm btn-outline-dark"
                data-bs-toggle="tooltip"
                title="Priprema predmera: pregled, upload i predlog dinamike">
                <i class="bi bi-sort-numeric-down"></i> Priprema predmera
            </a>
            @endif
            <a href="{{ route('uputstvo.import-dinamike') }}"
                class="btn btn-sm btn-warning btn-outline-dark"
                target="_blank"
                data-bs-toggle="tooltip"
                title="Uputstvo za importovanje dinamike kroz Excel">
                <span style="font-size: 1.5em; text-shadow: 0 0 2px rgba(0,0,0,0.8);">📖</span> Uputstvo<span style="font-size: 1em;"> ↗</span>
            </a>
            <a href="{{ route('uputstvo.komunikacija-mail') }}"
                class="btn btn-sm btn-outline-primary"
                target="_blank"
                rel="noopener"
                data-bs-toggle="tooltip"
                title="Kako koristiti Komunikaciju (mail) i vezu sa dinamikom">
                <i class="bi bi-envelope"></i> Mail — uputstvo
            </a>
            <a href="{{ route('dinamika.change-history', $project) }}"
                class="btn btn-sm btn-outline-secondary"
                data-bs-toggle="tooltip"
                title="Kompletna istorija izmena sa datumima (analitika)">
                <i class="bi bi-clock-history"></i> Istorija izmena
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif
    @if(session('dinamika_cascade'))
        @php $cascadeRows = session('dinamika_cascade'); @endphp
        @if(is_array($cascadeRows) && count($cascadeRows) > 0)
        <div class="alert alert-info alert-dismissible fade show">
            <div class="fw-semibold mb-1">Izmene na povezanim stavkama (odstupanje na početku)</div>
            <ul class="mb-2 small">
                @foreach($cascadeRows as $row)
                    <li>
                        @if(!empty($row['gantt_url']))
                            <a href="{{ $row['gantt_url'] }}" target="_blank" rel="noopener">{{ $row['opis'] ?? 'Stavka' }}</a>
                        @else
                            {{ $row['opis'] ?? 'Stavka' }}
                        @endif
                        — {{ $row['izmena'] ?? '' }}
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('plan-ugovaranja.gantt-view', $project->id) }}" class="btn btn-sm btn-outline-primary">Otvori Gantt</a>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        @endif
    @endif

    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(session('warning'))
    <div class="alert alert-warning alert-dismissible fade show">
        {{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible fade show">
        <div class="fw-semibold">Stavka nije sačuvana.</div>
        <ul class="mb-0">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(empty($hasWbsKodColumn) && !empty($canSeeWbs))
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i>
        Kolona <strong>WBS kod</strong> još nije u bazi. Pokrenite migraciju:
        <code>php artisan migrate</code>
        (fajl <code>2026_07_09_000001_add_wbs_kod_to_dinamika_izvodjenjas.php</code>).
    </div>
    @endif

    @if(!$canEdit)
    <div class="alert alert-warning">
        <i class="bi bi-eye"></i> <strong>Režim pregleda:</strong> Imate dozvolu samo za pregled dinamike. Izmene mogu vršiti Admin, Koordinator projekta, Plan i analiza, Rukovodilac radova na gradilištu AG ili Menadžer gradilišne dokumentacije.
    </div>
    @endif

    @if($isDraft && $canEdit && $verzija > 0)
    <div class="alert alert-info border-primary">
        <div class="d-flex justify-content-between align-items-start">
            <div class="flex-grow-1">
                <i class="bi bi-pencil-square"></i> <strong>DRAFT Režim - Verzija {{ $verzija }}</strong>
                <p class="mb-0 mt-1">Ova verzija je u draft režimu. Možete dodavati i menjati stavke. Kliknite "Potvrdi verziju" kada završite izmene.</p>
            </div>
            <button type="button" class="btn btn-warning btn-outline-dark ms-3"
                data-bs-toggle="modal" data-bs-target="#confirmVersionModal">
                Potvrdi verziju
            </button>
        </div>
    </div>

    <!-- Confirm Version Modal -->
    <div class="modal fade" id="confirmVersionModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('dinamika.confirmVersion', [$project->id, $verzija]) }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title">Potvrdi verziju {{ $verzija }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Da li ste sigurni da želite da potvrdite verziju <strong>{{ $verzija }}</strong>?</p>
                        <p class="text-muted">Nakon potvrde, verzija postaje finalna i ne može se više menjati.</p>
                        <div class="alert alert-info mt-3">
                            <i class="bi bi-info-circle"></i> <strong>Obaveštenja će biti poslata:</strong>
                            <ul class="mb-0 mt-2">
                                <li>Koordinatoru projekta</li>
                                <li>Planeru</li>
                                <li>Admin/Superadmin korisnicima</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Odustani</button>
                        <button type="submit" class="btn btn-success">Potvrdi verziju</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    @elseif(!$isDraft && $verzija > 0)
    <div class="alert alert-success">
        <i class="bi bi-check-circle-fill"></i> <strong>Potvrđena verzija {{ $verzija }}</strong>
        @if($dinamikaStavke->first() && $dinamikaStavke->first()->potvrdjena_verzija_at)
        - Potvrđena {{ $dinamikaStavke->first()->potvrdjena_verzija_at->format('d.m.Y H:i') }}
        @if($dinamikaStavke->first()->potvrdioUser)
        od strane {{ $dinamikaStavke->first()->potvrdioUser->name }}
        @endif
        @endif
    </div>
    @endif

    <!-- Version Management -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <label class="mb-0"><strong>Verzija dinamike:</strong></label>
                    <select class="form-select form-select-sm mt-1" id="verzijaSelect">
                        @forelse($versions as $v)
                        <option value="{{ $v }}" {{ $v == $verzija ? 'selected' : '' }}>
                            Verzija {{ $v }} {{ $v == $latestVersion ? '(Poslednja)' : '' }}
                        </option>
                        @empty
                        <option value="1">Verzija 1 (Nova)</option>
                        @endforelse
                    </select>

                    @if($versionInfo && ($versionInfo->import_date || $versionInfo->import_file_name))
                    <div class="mt-2 small text-muted">
                        @if($versionInfo->import_date)
                        <div><i class="bi bi-calendar3"></i> {{ $versionInfo->import_date->format('d.m.Y H:i') }}</div>
                        @endif
                        @if($versionInfo->import_file_name)
                        <div class="d-flex align-items-center gap-1">
                            <i class="bi bi-file-earmark-excel"></i>
                            <span>{{ Str::limit($versionInfo->import_file_name, 40) }}</span>
                            @if($versionInfo->import_file_google_id)
                            <a href="https://drive.google.com/file/d/{{ $versionInfo->import_file_google_id }}/view"
                                target="_blank"
                                class="btn btn-sm btn-link p-0"
                                title="Pogledaj fajl na Google Drive">
                                <i class="bi bi-box-arrow-up-right"></i>
                            </a>
                            @endif
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
                <div class="col-md-8 text-end">
                    <a href="{{ route('dinamika.plan-files', ['project' => $project->id]) }}"
                        class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-file-earmark-plus"></i> Planovi objekta (PDF/JPG)
                    </a>
                    @if($canEdit && $latestVersion > 1 && $verzija == $latestVersion)
                    <form method="POST"
                        action="{{ route('dinamika.relink-plan', $project->id) }}"
                        class="d-inline"
                        onsubmit="return confirm('Prepoznati stavke verzije {{ $verzija }} u verziji {{ $latestVersion - 1 }} i preneti veze sa planom? Veza ide samo na poslednji nivo kategorije (vrsta, npr. Geodetski radovi) — ne na celu grupu i ne na svaku poziciju.');">
                        @csrf
                        <input type="hidden" name="verzija" value="{{ $verzija }}">
                        <button type="submit" class="btn btn-sm btn-outline-warning" title="Prenosi dodelu na plan sa prethodne verzije na poslednju (npr. posle Excel importa).">
                            <i class="bi bi-link-45deg"></i> Poveži sa planom iz v{{ $latestVersion - 1 }}
                        </button>
                    </form>
                    @endif
                    @if($canEdit && $verzija > 0 && !$isDraft)
                    @if($dinamikaStavke->count() > 0)
                    <form method="POST"
                        action="{{ route('dinamika.createVersion', $project->id) }}"
                        class="d-inline-flex align-items-center gap-2"
                        onsubmit="return confirm('Da li želite da kreirate novu verziju dinamike na osnovu trenutne verzije {{ $verzija }}?');">
                        @csrf
                        <input type="hidden" name="current_version" value="{{ $verzija }}">
                        <div class="form-check form-check-inline m-0">
                            <input class="form-check-input" type="checkbox" name="update_plan_ugovaranja" id="updatePlanInline" value="1">
                            <label class="form-check-label small" for="updatePlanInline">
                                Ažuriraj Plan ugovaranja
                            </label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">
                            <i class="bi bi-files"></i> Kreiraj novu verziju
                        </button>
                    </form>
                    @endif
                    @endif
                    @php
                        $upitKaoPriprema = blank($project->tender_id)
                            || ($project->tender && $project->tender->nacin_tenderisanja === 'priprema');
                    @endphp
                    @if($dinamikaStavke->count() > 0)
                    <a href="{{ route('dinamika.export', [$project->id, $verzija]) }}"
                        class="btn btn-sm btn-success">
                        <i class="bi bi-file-earmark-excel"></i> Preuzmi Excel
                    </a>
                    <button type="button"
                        class="btn btn-sm btn-outline-primary"
                        id="btnMailKomIzabrano"
                        title="Otvara stranicu Komunikacija (mail) sa pred popunjenim tekstom za sve označene stavke u tabeli">
                        <i class="bi bi-envelope"></i> {{ $upitKaoPriprema ? 'Mail komunikacija' : 'Mail (izabrane)' }}
                    </button>
                    @if($upitKaoPriprema)
                    <button type="button"
                        class="btn btn-sm btn-outline-success"
                        id="btnPosaljiUpitPonudu"
                        title="Otvara formu za slanje. Partnera birate na formi. Mail se ne šalje.">
                        <i class="bi bi-send"></i> Pošalji upit za ponudu
                    </button>
                    @endif
                    @endif
                    @if($canEdit && $isDraft && $verzija > 0)
                    <button type="button" class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#addStavkaModal">
                        Dodaj stavku
                    </button>
                    @elseif($canEdit && $verzija == 0)
                    <button type="button" class="btn btn-sm btn-warning btn-outline-dark" onclick="createFirstVersion()">
                        Kreiraj prvu verziju
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            <strong>Filteri</strong>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('dinamika.manage', $project->id) }}" class="row g-2 align-items-end">
                <input type="hidden" name="verzija" value="{{ $verzija }}">
                @if(!empty($sortWbs))
                    <input type="hidden" name="sort_wbs" value="{{ $sortWbs }}">
                @endif

                <div class="col-12">
                    <label class="form-label mb-1" for="filter_pretraga">Pretraga po tekstu</label>
                    <input type="search"
                        class="form-control form-control-sm"
                        name="pretraga"
                        id="filter_pretraga"
                        value="{{ $filterPretraga ?? '' }}"
                        placeholder="Tekst iz opisa, WBS koda ili kategorija (šifra / naziv grupe, vrste, pozicije, podpozicije)…"
                        autocomplete="off">
                </div>

                <div class="col-lg-4 col-md-6">
                    <label class="form-label mb-1">Grupa radova</label>
                    <select class="form-select form-select-sm" name="grupa_radova_id" id="filter_grupa">
                        <option value="">Sve</option>
                        @foreach($grupe as $g)
                            <option value="{{ $g->id }}" {{ (string)($filterGrupa ?? '') === (string)$g->id ? 'selected' : '' }}>
                                {{ $g->sifra }} - {{ $g->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-4 col-md-6">
                    <label class="form-label mb-1">Vrsta radova</label>
                    <select class="form-select form-select-sm" name="vrsta_radova_id" id="filter_vrsta">
                        <option value="">Sve</option>
                        @foreach($vrste as $v)
                            <option value="{{ $v->id }}"
                                data-grupa="{{ $v->grupa_radova_id }}"
                                {{ (string)($filterVrsta ?? '') === (string)$v->id ? 'selected' : '' }}>
                                {{ $v->sifra }} - {{ $v->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label mb-1">Planirano od</label>
                    <input type="date" class="form-control form-control-sm" name="plan_od" value="{{ $filterPlanOd ?? '' }}">
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="form-label mb-1">Planirano do</label>
                    <input type="date" class="form-control form-control-sm" name="plan_do" value="{{ $filterPlanDo ?? '' }}">
                </div>

                <div class="col-12 col-lg-auto d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary">Primeni</button>
                    <a class="btn btn-sm btn-outline-secondary"
                       href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $verzija]) }}">
                        Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Dinamika Table -->
    <div class="card shadow-sm">
        <div class="card-body">
            @if($dinamikaStavke->count() > 0)
            @include('dinamika.panel.partials.status-badges-legend')
            @php
                $wbsSortBaseQuery = array_filter([
                    'verzija' => $verzija,
                    'grupa_radova_id' => $filterGrupa ?? null,
                    'vrsta_radova_id' => $filterVrsta ?? null,
                    'plan_od' => $filterPlanOd ?? null,
                    'plan_do' => $filterPlanDo ?? null,
                    'pretraga' => $filterPretraga ?? null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover">
                    <thead class="table-light">
                        <tr>
                            <th style="width:38px;" class="text-center align-middle" title="Za grupno slanje na Komunikaciju (mail)">
                                <input type="checkbox" class="form-check-input m-0" id="js-mail-pick-din-all" aria-label="Označi sve stavke za mail">
                            </th>
                            @if(!empty($canSeeKategorije))
                            <th style="width: 9.5rem; max-width: 9.5rem;">Kategorije</th>
                            @endif
                            @if(!empty($hasWbsKodColumn) && !empty($canSeeWbs))
                            <th style="width: 4.5rem; max-width: 4.5rem;" class="px-1">
                                <div class="d-flex flex-column align-items-center gap-1">
                                    <span class="small fw-semibold" title="WBS kod">WBS</span>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Sortiranje po WBS kodu">
                                        <a href="{{ route('dinamika.manage', array_merge(['project' => $project->id], $wbsSortBaseQuery, ['sort_wbs' => 'asc'])) }}"
                                           class="btn btn-outline-dark px-1 py-0 lh-1 {{ ($sortWbs ?? '') === 'asc' ? 'active' : '' }}"
                                           style="font-size: 10px;"
                                           title="Sortiraj WBS rastuće"
                                           aria-label="Sortiraj WBS rastuće">↑</a>
                                        <a href="{{ route('dinamika.manage', array_merge(['project' => $project->id], $wbsSortBaseQuery, ['sort_wbs' => 'desc'])) }}"
                                           class="btn btn-outline-dark px-1 py-0 lh-1 {{ ($sortWbs ?? '') === 'desc' ? 'active' : '' }}"
                                           style="font-size: 10px;"
                                           title="Sortiraj WBS opadajuće"
                                           aria-label="Sortiraj WBS opadajuće">↓</a>
                                    </div>
                                </div>
                            </th>
                            @endif
                            <th>Ugovoreni izvođač</th>
                            <th>Opis radova</th>
                            <th>Napomena</th>
                            <th>Realni početak</th>
                            <th>Realni kraj</th>
                            <th>Status</th>
                            {{-- Izmene: dugme u koloni Akcije (ispod Potvrđeno) --}}
                            {{-- <th>Plan lokacije</th> --}}
                            <!-- <th>Vrednost</th> -->
                            @if(!empty($canSeeActions))
                            <th style="min-width: 11rem;">Akcije</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dinamikaStavke as $stavka)
                        <tr id="dinamika-stavka-{{ $stavka->id }}" @class(['table-warning' => !empty($highlightDinamikaId) && (int) $highlightDinamikaId === (int) $stavka->id])>
                            <td class="text-center align-middle">
                                <input type="checkbox" class="form-check-input js-mail-pick-din m-0" value="{{ $stavka->id }}" aria-label="Stavka #{{ $stavka->id }} za mail">
                            </td>
                            @if(!empty($canSeeKategorije))
                            <td class="px-1 align-top" style="width: 9.5rem; max-width: 9.5rem; font-size: 11px; line-height: 1.25;">
                                @include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka, 'compact' => true])
                                @php
                                    $katLines = array_values(array_filter([
                                        $stavka->grupaRadova ? ($stavka->grupaRadova->sifra . ' ' . $stavka->grupaRadova->naziv) : (!empty($stavka->grupa_radova_id) ? ('#' . $stavka->grupa_radova_id) : null),
                                        $stavka->vrstaRadova ? ($stavka->vrstaRadova->sifra . ' ' . $stavka->vrstaRadova->naziv) : (!empty($stavka->vrsta_radova_id) ? ('#' . $stavka->vrsta_radova_id) : null),
                                        $stavka->pozicijaRadova ? ($stavka->pozicijaRadova->sifra . ' ' . Str::limit($stavka->pozicijaRadova->naziv, 40)) : (!empty($stavka->pozicija_radova_id) ? ('#' . $stavka->pozicija_radova_id) : null),
                                        $stavka->podpozicijaRadova ? ($stavka->podpozicijaRadova->sifra . ' ' . $stavka->podpozicijaRadova->naziv) : (!empty($stavka->podpozicija_radova_id) ? ('#' . $stavka->podpozicija_radova_id) : null),
                                    ]));
                                @endphp
                                @if($katLines !== [])
                                    <div class="d-flex flex-column gap-0" title="{{ e(implode(' / ', $katLines)) }}">
                                        @foreach($katLines as $katLine)
                                            <div class="text-break">{{ $katLine }}</div>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            @endif
                            @if(!empty($hasWbsKodColumn) && !empty($canSeeWbs))
                            <td class="small px-1 text-center align-middle" style="width: 4.5rem; max-width: 4.5rem;">
                                <span class="d-inline-block text-truncate w-100" style="font-size: 11px; max-width: 4.2rem;" title="{{ e($stavka->wbs_kod ?: '') }}">
                                    {{ $stavka->wbs_kod ?: '—' }}
                                </span>
                            </td>
                            @endif
                            <td class="small">
                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka, 'compact' => true])</div>
                                @php
                                    $planRow = $stavka->planUgovaranja;
                                    $partnerNaziv = $planRow ? trim((string) ($planRow->poslovniPartner?->naziv ?? '')) : '';
                                    $kooperantTxt = $planRow ? trim((string) ($planRow->kooperant ?? '')) : '';
                                    $izvodjacPrikaz = $partnerNaziv !== '' ? $partnerNaziv : ($kooperantTxt !== '' ? $kooperantTxt : null);
                                    $planUgovoreno = $planRow && (($planRow->status ?? '') === 'ugovoreno');
                                @endphp
                                @if($planRow)
                                    @if($planUgovoreno)
                                        <span class="d-inline-block rounded-circle bg-success" style="width: 10px; height: 10px; vertical-align: middle;" title="Ugovoreno" aria-label="Ugovoreno"></span>
                                    @else
                                        <span class="badge bg-secondary">Nije ugovoreno</span>
                                    @endif
                                    <div class="mt-1">{{ $izvodjacPrikaz ?? '—' }}</div>
                                @else
                                    <span class="text-muted">Bez veze sa planom</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $opisFull = trim((string) ($stavka->opis_radova ?? ''));
                                    $opisShort = $opisFull !== '' ? \Illuminate\Support\Str::limit($opisFull, 60) : '—';
                                    $kolicinaFmt = ($stavka->kolicina !== null && $stavka->kolicina !== '')
                                        ? rtrim(rtrim(number_format((float) $stavka->kolicina, 3, ',', '.'), '0'), ',')
                                        : '—';
                                    $pocetakIrFmt = $stavka->pocetak_ir ? \Carbon\Carbon::parse($stavka->pocetak_ir)->format('d.m.Y') : '—';
                                    $krajIrFmt = $stavka->kraj_ir ? \Carbon\Carbon::parse($stavka->kraj_ir)->format('d.m.Y') : '—';
                                @endphp
                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka, 'compact' => true])</div>
                                <button type="button"
                                        class="btn btn-link btn-sm p-0 text-start text-decoration-underline js-dinamika-opis-popover"
                                        style="white-space: normal; max-width: 280px;"
                                        data-opis="{{ e($opisFull !== '' ? $opisFull : '—') }}"
                                        data-jm="{{ e($stavka->jedinica_mere ?: '—') }}"
                                        data-kolicina="{{ e($kolicinaFmt) }}"
                                        data-pocetak-ir="{{ e($pocetakIrFmt) }}"
                                        data-kraj-ir="{{ e($krajIrFmt) }}"
                                        data-sheet="{{ e(trim((string) ($stavka->predmer_source_sheet ?? '')) ?: '—') }}"
                                        data-oznaka="{{ e(trim((string) ($stavka->pozicija_predmera ?? $stavka->sifra ?? '')) ?: '—') }}"
                                        data-draft="{{ e(!empty($stavka->predmer_prepare_draft_id) ? ('#'.$stavka->predmer_prepare_draft_id) : '—') }}"
                                        data-pozicija-mapirana="{{ !empty($stavka->pozicija_radova_id) ? '1' : '0' }}">
                                    {{ $opisShort }}
                                </button>
                                @php
                                    $oznakaUnder = trim((string) ($stavka->pozicija_predmera ?? $stavka->sifra ?? ''));
                                    $sheetUnder = trim((string) ($stavka->predmer_source_sheet ?? ''));
                                @endphp
                                @if($sheetUnder !== '' || ($oznakaUnder !== '' && empty($stavka->pozicija_radova_id)))
                                    <div class="small text-muted mt-1" style="font-size: 11px; max-width: 280px;">
                                        @if($sheetUnder !== '')
                                            <span title="Sheet iz predmera">{{ \Illuminate\Support\Str::limit($sheetUnder, 28) }}</span>
                                        @endif
                                        @if($oznakaUnder !== '' && empty($stavka->pozicija_radova_id))
                                            @if($sheetUnder !== '') · @endif
                                            <span class="text-warning" title="Oznaka pozicije nije mapirana u kategoriju">oznaka {{ $oznakaUnder }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                @php
                                    $napFull = trim((string) ($stavka->napomene ?? ''));
                                    $napShort = $napFull !== '' ? \Illuminate\Support\Str::limit($napFull, 40) : '—';
                                    $lokacijaNap = trim((string) ($stavka->lokacija_na_objektu_opis ?? ''));
                                @endphp
                                @if($napFull !== '' || $lokacijaNap !== '')
                                    <button type="button"
                                            class="btn btn-link btn-sm p-0 text-start text-decoration-underline js-dinamika-napomene-popover"
                                            style="white-space: normal; max-width: 220px;"
                                            data-napomene="{{ e($napFull !== '' ? $napFull : '—') }}"
                                            data-lokacija="{{ e($lokacijaNap !== '' ? $lokacijaNap : '—') }}">
                                        {{ $napShort }}
                                    </button>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>{{ $stavka->realni_pocetak ? \Carbon\Carbon::parse($stavka->realni_pocetak)->format('d.m.Y') : '-' }}</td>
                            <td>{{ $stavka->realni_kraj ? \Carbon\Carbon::parse($stavka->realni_kraj)->format('d.m.Y') : '-' }}</td>
                            <td>
                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka])</div>
                                @php
                                    $planStart = $stavka->pocetak_ir ? \Carbon\Carbon::parse($stavka->pocetak_ir) : null;
                                    $planEnd = $stavka->kraj_ir ? \Carbon\Carbon::parse($stavka->kraj_ir) : null;
                                    $realStart = $stavka->realni_pocetak ? \Carbon\Carbon::parse($stavka->realni_pocetak) : null;
                                    $realEnd = $stavka->realni_kraj ? \Carbon\Carbon::parse($stavka->realni_kraj) : null;

                                    $startDelayDays = ($planStart && $realStart && $realStart->gt($planStart))
                                        ? $planStart->diffInDays($realStart)
                                        : null;
                                    $endDelayDays = ($planEnd && $realEnd && $realEnd->gt($planEnd))
                                        ? $planEnd->diffInDays($realEnd)
                                        : null;
                                @endphp
                                <span class="badge bg-{{ $stavka->status_aktivnosti === 'zavrseno' ? 'success' : ($stavka->status_aktivnosti === 'u_toku' ? 'warning' : 'secondary') }}">
                                    {{ $stavka->status_aktivnosti ?? 'planirano' }}
                                </span>
                                @if($startDelayDays !== null && $startDelayDays > 0)
                                    <span class="badge bg-danger ms-1">Kasni start +{{ (int) $startDelayDays }}d</span>
                                @endif
                                @if($endDelayDays !== null && $endDelayDays > 0)
                                    <span class="badge bg-danger ms-1">Kasni kraj +{{ (int) $endDelayDays }}d</span>
                                @endif
                                @if(($stavka->label ?? '') === 'kriticna')
                                    <span class="badge bg-danger ms-1">Kritična</span>
                                @elseif(($stavka->label ?? '') === 'stop')
                                    <span class="badge bg-dark ms-1">STOP</span>
                                @endif
                                <div class="mt-1">
                                    @if(empty($stavka->copied_from_id))
                                        <span class="badge bg-info text-dark">Novo</span>
                                    @elseif(!empty($stavka->is_changed))
                                        <button type="button"
                                            class="badge bg-warning text-dark border-0 js-dinamika-diff"
                                            style="cursor:pointer;"
                                            data-project-id="{{ $project->id }}"
                                            data-stavka-id="{{ $stavka->id }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#dinamikaDiffModal">
                                            Izmenjeno
                                        </button>
                                    @else
                                        <span class="badge bg-light text-dark border">Kopirano</span>
                                    @endif
                                </div>
                                @if(empty($canSeeActions))
                                    <div class="mt-1">@include('dinamika.panel.partials.izmene-button', ['stavka' => $stavka])</div>
                                @endif
                            </td>
                            {{-- Lokacija na objektu (sakriveno) --}}
                            <!-- <td class="text-end">
                                        @if($stavka->planirana_vrednost_radova)
                                            {{ number_format($stavka->planirana_vrednost_radova, 2, ',', '.') }}
                                        @else
                                            -
                                        @endif
                                    </td> -->
                            @if(!empty($canSeeActions))
                            <td class="text-center">
                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka])</div>
                                <div class="d-flex flex-column gap-1 align-items-stretch">
                                @if(!empty($upitKaoPriprema))
                                <label class="small d-flex align-items-center gap-1 mb-0">
                                    <input type="checkbox"
                                        class="form-check-input js-upit-ponuda-pick m-0"
                                        value="{{ $stavka->id }}"
                                        aria-label="Dodaj stavku #{{ $stavka->id }} na Pošalji upit za ponudu">
                                    Za upit
                                </label>
                                @endif
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary js-mail-upit"
                                    data-stavka-id="{{ $stavka->id }}"
                                    title="Otvara Komunikaciju (mail). Ako su u prvoj koloni označene stavke, prosleđuju se sve označene; ako ništa nije označeno — samo ova stavka.">
                                    <i class="bi bi-envelope"></i> {{ !empty($upitKaoPriprema) ? 'Mail komunikacija' : 'Upit' }}
                                </button>
                                @php
                                    $canSendPonudaInv = auth()->user() && auth()->user()->hasAnyRole([
                                        'admin', 'superadmin',
                                        'Referent tehnicke pripreme', 'Referent tehničke pripreme',
                                        'Project Manager',
                                    ]);
                                @endphp
                                @if(!empty($stavka->dopunska_ponuda) && $canSendPonudaInv)
                                    <a href="{{ route('projects.communication.mail', $project) }}?dopunska_ponuda=1&dinamika_ids%5B%5D={{ $stavka->id }}"
                                       class="btn btn-sm btn-warning btn-outline-dark"
                                       title="Pošalji ponudu investitoru za dopunske radove preko Komunikacije (mail)">
                                        <i class="bi bi-send"></i> Ponuda investitoru
                                    </a>
                                @endif
                                @if($canEdit && $isDraft)
                                <button type="button" class="btn btn-sm btn-warning  btn-large"
                                    data-id="{{ $stavka->id }}"
                                    data-item='@json($stavka->toArray())'
                                    data-opis="{{ e($stavka->opis_radova) }}"
                                    data-pocetak="{{ $stavka->pocetak_ir ? $stavka->pocetak_ir->format('Y-m-d') : '' }}"
                                    data-kraj="{{ $stavka->kraj_ir ? $stavka->kraj_ir->format('Y-m-d') : '' }}"
                                    data-status="{{ $stavka->status_aktivnosti }}"
                                    data-label="{{ $stavka->label ?? '' }}"
                                    data-sifra-ugovaranja="{{ $stavka->sifra_ugovaranja }}"
                                    data-grupa-id="{{ $stavka->grupa_radova_id }}"
                                    data-grupa-sifra="{{ $stavka->grupaRadova->sifra ?? '' }}"
                                    data-grupa-naziv="{{ $stavka->grupaRadova->naziv ?? '' }}"
                                    data-vrsta-id="{{ $stavka->vrsta_radova_id }}"
                                    data-vrsta-sifra="{{ $stavka->vrstaRadova->sifra ?? '' }}"
                                    data-vrsta-naziv="{{ $stavka->vrstaRadova->naziv ?? '' }}"
                                    data-pozicija-id="{{ $stavka->pozicija_radova_id }}"
                                    data-podpozicija-id="{{ $stavka->podpozicija_radova_id }}"
                                    data-jedinica_mere="{{ $stavka->jedinica_mere ?? '' }}"
                                    data-kolicina="{{ $stavka->kolicina ?? '' }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editStavkaModal-{{ $stavka->id }}">
                                    <i class="bi bi-pencil"></i>IZMENI
                                </button>
                                <form method="POST" action="{{ route('dinamika.destroy', [$project->id, $stavka->id]) }}"
                                    style="display:inline;"
                                    onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovu stavku?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger btn-large">
                                        <i class="bi bi-trash"></i>OBRIŠI
                                    </button>
                                </form>
                                @elseif(!$isDraft)
                                <span class="badge bg-success">Potvrđeno</span>
                                @include('dinamika.panel.partials.izmene-button', ['stavka' => $stavka])
                                @else
                                <span class="text-muted small">Samo pregled</span>
                                @include('dinamika.panel.partials.izmene-button', ['stavka' => $stavka])
                                @endif
                                @if($canEdit && $isDraft)
                                    @include('dinamika.panel.partials.izmene-button', ['stavka' => $stavka])
                                @endif
                                </div>
                            </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                    <!-- <tfoot class="table-light">
                            <tr>
                                <td colspan="9" class="text-end"><strong>Ukupno:</strong></td>
                                <td class="text-end"><strong>{{ number_format($dinamikaStavke->sum('planirana_vrednost_radova'), 2, ',', '.') }}</strong></td>
                                <td></td>
                            </tr>
                        </tfoot> -->
                </table>
            </div>

            <!-- Per-row edit modals (server-side prefill) -->
            @foreach($dinamikaStavke as $stavka)
            <div class="modal fade" id="editStavkaModal-{{ $stavka->id }}" tabindex="-1" data-bs-focus="false">
                <div class="modal-dialog modal-lg modal-dialog-scrollable">
                    <form method="POST" action="{{ route('dinamika.update', [$project->id, $stavka->id]) }}" class="edit-stavka-form" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="verzija_br" value="{{ $stavka->verzija_br }}">
                        <div class="modal-content">
                            <div class="modal-header bg-warning">
                                <h5 class="modal-title d-flex flex-wrap align-items-center gap-2">
                                    <span>Izmeni stavku dinamike</span>
                                    @include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka])
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body js-dinamika-edit-step-1">
                                <!-- @include('dinamika.panel.form', ['edit' => true, 'stavka_id' => $stavka->id . '_', 'stavka' => $stavka]) -->
                                @php
                                // per-row unique prefix (e.g. 123_)
                                $stavka_id = $stavka->id . '_';
                                @endphp

                                <div class="row g-2">
                                    <div class="col-12">
                                        <div class="fw-semibold small text-uppercase text-muted mb-1">Realni datum</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}realni_pocetak" class="form-label small mb-1">Realni početak</label>
                                        <input type="date"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}realni_pocetak"
                                            name="realni_pocetak"
                                            value="{{ $stavka->realni_pocetak ? $stavka->realni_pocetak->format('Y-m-d') : '' }}">
                                        <div class="form-text small">Dopunska: planirani datumi se pomeraju prema realnom početku.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}realni_kraj" class="form-label small mb-1">Realni kraj</label>
                                        <input type="date"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}realni_kraj"
                                            name="realni_kraj"
                                            value="{{ $stavka->realni_kraj ? $stavka->realni_kraj->format('Y-m-d') : '' }}">
                                        <div class="form-text small">Nije obavezno: ako ostane prazno, računa se kao realni početak + trajanje.</div>
                                    </div>

                                    <div class="col-12">
                                        <input type="hidden" name="dopunska_ponuda" value="0">
                                        <div class="form-check">
                                            <input type="checkbox"
                                                   class="form-check-input"
                                                   id="{{ $stavka_id }}dopunska_ponuda"
                                                   name="dopunska_ponuda"
                                                   value="1"
                                                   {{ !empty($stavka->dopunska_ponuda) ? 'checked' : '' }}>
                                            <label class="form-check-label" for="{{ $stavka_id }}dopunska_ponuda">
                                                Dopunska ponuda
                                            </label>
                                            <div class="form-text small">
                                                Pri unosu realnog početka planirani početak/kraj se pomeraju za isti broj dana.
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12"><hr class="my-1"></div>

                                    {{--
                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}sifra_ugovaranja" class="form-label small mb-1">Šifra ugovaranja</label>
                                        <input type="text"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}sifra_ugovaranja"
                                            name="sifra_ugovaranja">
                                    </div>
                                    --}}

                                    @if(!empty($hasWbsKodColumn) && !empty($canSeeWbs))
                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}wbs_kod" class="form-label small mb-1">WBS kod</label>
                                        <input type="text"
                                            class="form-control form-control-sm bg-light"
                                            id="{{ $stavka_id }}wbs_kod"
                                            value="{{ $stavka->wbs_kod ?? '' }}"
                                            placeholder="npr. 1.2.3"
                                            readonly
                                            tabindex="-1">
                                        <div class="form-text small">WBS se ne menja ručno (dolazi iz importa).</div>
                                    </div>
                                    @endif

                                    <div class="col-12">
                                        <label for="{{ $stavka_id }}opis_radova" class="form-label small mb-1">Opis radova</label>
                                        <textarea class="form-control form-control-sm"
                                            id="{{ $stavka_id }}opis_radova"
                                            name="opis_radova"
                                            rows="3">{{ $stavka->opis_radova ?? '' }}</textarea>
                                    </div>

                                    <div class="col-12">
                                        <label for="{{ $stavka_id }}napomene" class="form-label small mb-1">Napomene (faza)</label>
                                        <textarea class="form-control form-control-sm"
                                            id="{{ $stavka_id }}napomene"
                                            name="napomene"
                                            rows="2">{{ $stavka->napomene ?? '' }}</textarea>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}status_aktivnosti" class="form-label small mb-1">Status aktivnosti</label>
                                        <select class="form-select form-select-sm" id="{{ $stavka_id }}status_aktivnosti" name="status_aktivnosti">
                                            @php
                                                $rawStatus = mb_strtolower(trim((string) ($stavka->status_aktivnosti ?? '')), 'UTF-8');
                                                $currentStatus = match (true) {
                                                    $rawStatus === '' => 'planirano',
                                                    in_array($rawStatus, ['planirano', 'planirana', 'planiran'], true) => 'planirano',
                                                    in_array($rawStatus, ['u_toku', 'u toku', 'utoku'], true) => 'u_toku',
                                                    in_array($rawStatus, ['zavrseno', 'završeno', 'zavrsena', 'završena'], true) => 'zavrseno',
                                                    in_array($rawStatus, ['odlozeno', 'odloženo', 'odlozena', 'odložena'], true) => 'odlozeno',
                                                    default => $rawStatus,
                                                };
                                                if (! in_array($currentStatus, ['planirano', 'u_toku', 'zavrseno', 'odlozeno'], true)) {
                                                    $currentStatus = 'planirano';
                                                }
                                            @endphp
                                            <option value="planirano" @selected($currentStatus === 'planirano')>Planirano</option>
                                            <option value="u_toku" @selected($currentStatus === 'u_toku')>U toku</option>
                                            <option value="zavrseno" @selected($currentStatus === 'zavrseno')>Završeno</option>
                                            <option value="odlozeno" @selected($currentStatus === 'odlozeno')>Odloženo</option>
                                        </select>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}label" class="form-label small mb-1">Label</label>
                                        <select class="form-select form-select-sm" id="{{ $stavka_id }}label" name="label">
                                            @php $currentLabel = (string) ($stavka->label ?? ''); @endphp
                                            <option value="" @selected($currentLabel === '')>—</option>
                                            <option value="kriticna" @selected($currentLabel === 'kriticna')>Kritična</option>
                                            <option value="stop" @selected($currentLabel === 'stop')>STOP</option>
                                        </select>
                                    </div>
                                    @if(\Illuminate\Support\Facades\Schema::hasColumn('dinamika_izvodjenjas', 'akvizacioni_trosak'))
                                    <div class="col-12 col-md-6">
                                        <input type="hidden" name="akvizacioni_trosak" value="0">
                                        <div class="form-check mt-md-4">
                                            <input class="form-check-input" type="checkbox" value="1"
                                                   id="{{ $stavka_id }}akvizacioni_trosak" name="akvizacioni_trosak"
                                                   @checked((bool) ($stavka->akvizacioni_trosak ?? false))>
                                            <label class="form-check-label" for="{{ $stavka_id }}akvizacioni_trosak">
                                                Direktni troškovi
                                            </label>
                                        </div>
                                        <div class="form-text">Ne ulazi u listu pozicija bez ugovora za izvođenje na Ganttu.</div>
                                    </div>
                                    @endif

                                    @include('dinamika.panel.partials.kategorije-fields', [
                                        'stavka_id' => $stavka_id,
                                        'stavka' => $stavka,
                                        'grupe' => $grupe,
                                        'vrste' => $vrste,
                                        'pozicije' => $pozicije,
                                        'podpozicije' => $podpozicije,
                                        'compact' => true,
                                        'canCreateKategorija' => $canEdit ?? false,
                                    ])

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}jedinica_mere" class="form-label small mb-1">Jedinica mere</label>
                                        <input type="text"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}jedinica_mere"
                                            name="jedinica_mere"
                                            value="{{ $stavka->jedinica_mere ?? '' }}"
                                            placeholder="npr. m2, m3, kom">
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}kolicina" class="form-label small mb-1">Količina</label>
                                        <input type="text"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}kolicina"
                                            name="kolicina"
                                            value="{{ $stavka->kolicina !== null && $stavka->kolicina !== '' ? rtrim(rtrim(number_format((float) $stavka->kolicina, 3, ',', '.'), '0'), ',') : '' }}"
                                            placeholder="npr. 12,5">
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}pocetak_ir" class="form-label small mb-1">Početak IR</label>
                                        <input type="date"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}pocetak_ir"
                                            name="pocetak_ir"
                                            value="{{ $stavka->pocetak_ir ? $stavka->pocetak_ir->format('Y-m-d') : '' }}">
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="{{ $stavka_id }}kraj_ir" class="form-label small mb-1">Kraj IR</label>
                                        <input type="date"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}kraj_ir"
                                            name="kraj_ir"
                                            value="{{ $stavka->kraj_ir ? $stavka->kraj_ir->format('Y-m-d') : '' }}">
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="{{ $stavka_id }}trajanje" class="form-label small mb-1">Trajanje</label>
                                        <input type="text"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}trajanje"
                                            name="trajanje"
                                            value="{{ $stavka->trajanje ?? '' }}"
                                            placeholder="npr. 7 days">
                                    </div>

                                    <div class="col-12 col-md-2">
                                        <label for="{{ $stavka_id }}msp_id" class="form-label small mb-1">MS Project ID</label>
                                        <input type="number"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}msp_id"
                                            name="msp_id"
                                            min="1"
                                            value="{{ $stavka->msp_id ?? '' }}"
                                            placeholder="npr. 2">
                                    </div>

                                    <div class="col-12 col-md-3">
                                        <label for="{{ $stavka_id }}prethodnici" class="form-label small mb-1">Prethodne aktivnosti</label>
                                        <input type="text"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}prethodnici"
                                            name="prethodnici"
                                            value="{{ $stavka->prethodnici ?? '' }}"
                                            placeholder="npr. 2SS+10 days">
                                        @if(method_exists($stavka, 'predecessorDisplayLines'))
                                            @php $predLines = $stavka->predecessorDisplayLines(); @endphp
                                            @if(!empty($predLines))
                                                <div class="form-text small">{{ implode(' · ', $predLines) }}</div>
                                            @endif
                                        @endif
                                    </div>

                                    <div class="col-12 col-md-3">
                                        <label for="{{ $stavka_id }}naslednici" class="form-label small mb-1">Nasledne aktivnosti</label>
                                        <input type="text"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}naslednici"
                                            name="naslednici"
                                            value="{{ $stavka->naslednici ?? '' }}"
                                            placeholder="npr. 6SS+72 days,8SS">
                                        @if(method_exists($stavka, 'successorDisplayLines'))
                                            @php $succLines = $stavka->successorDisplayLines(); @endphp
                                            @if(!empty($succLines))
                                                <div class="form-text small">{{ implode(' · ', $succLines) }}</div>
                                            @endif
                                        @endif
                                    </div>

                                    {{-- Lokacija na objektu (privremeno isključeno) --}}

                                    <div class="col-12">
                                        <label for="{{ $stavka_id }}dokument_izmene" class="form-label small mb-1">Dokument izmene (PDF/JPG/PNG)</label>
                                        <input type="file"
                                            class="form-control form-control-sm"
                                            id="{{ $stavka_id }}dokument_izmene"
                                            name="dokument_izmene"
                                            accept=".pdf,.jpg,.jpeg,.png">
                                        @if(!empty($stavka->dokument_izmene_path))
                                            <div class="form-text">
                                                Trenutni dokument:
                                                <a href="{{ $stavka->dokument_izmene_path }}" target="_blank">Otvori</a>
                                            </div>
                                        @endif
                                    </div>

                                </div>

                            </div>
                            <div class="modal-body js-dinamika-edit-step-2 d-none">
                                <p class="mb-2 js-dinamika-delay-lead"></p>
                                <p class="small text-muted">Pri čuvanju se planirani i postojeći realni datumi naslednih aktivnosti pomeraju po lancu (FS/SS/FF/SF i pomeraj). Ako novi kraj izađe iz ugovorenog roka završetka radova (10+ dana), šalje se obaveštenje koordinatoru i direktorima.</p>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Pozicija</th>
                                                <th>Veza</th>
                                                <th>Plan</th>
                                                <th>Procena zbog kašnjenja</th>
                                                <th class="text-end">Δ</th>
                                            </tr>
                                        </thead>
                                        <tbody class="js-dinamika-delay-body"></tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="modal-footer js-dinamika-edit-step-1-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                <button type="submit" class="btn btn-warning">Ažuriraj</button>
                            </div>
                            <div class="modal-footer js-dinamika-edit-step-2-footer d-none">
                                <button type="button" class="btn btn-outline-secondary js-dinamika-delay-back">Nazad</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Odustani</button>
                                <button type="button" class="btn btn-warning js-dinamika-delay-confirm">Sačuvaj ipak</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            @endforeach

            @else
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i> Nema stavki dinamike za verziju {{ $verzija }}.
                @if($canEdit && $verzija > 0)
                Kliknite "Dodaj stavku" da započnete.
                @elseif($canEdit && $verzija == 0)
                Kliknite "Kreiraj prvu verziju" da započnete.
                @endif
            </div>
            @endif
        </div>
    </div>
</div>

{{-- Plan location modal (privremeno isključeno) --}}

<!-- Diff modal (shared) -->
<div class="modal fade" id="dinamikaDiffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Razlike stavke dinamike</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="dinamikaDiffMeta" class="small text-muted mb-2"></div>
                <div id="dinamikaDiffAlert"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                            <tr>
                                <th style="width: 35%;">Polje</th>
                                <th style="width: 32.5%;">Pre (stara stavka)</th>
                                <th style="width: 32.5%;">Posle (nova stavka)</th>
                            </tr>
                        </thead>
                        <tbody id="dinamikaDiffTbody">
                            <tr>
                                <td colspan="3" class="text-muted">Klikni na “Izmenjeno” da učitam razlike.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

<!-- Istorija izmena stavke (audit log) -->
<div class="modal fade" id="dinamikaStavkaHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-clock-history"></i> Istorija izmena stavke</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="dinamikaHistoryMeta" class="small text-muted mb-3"></div>
                <div id="dinamikaHistoryList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

<!-- Add Stavka Modal -->
<div class="modal fade" id="addStavkaModal" tabindex="-1" data-bs-focus="false">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('dinamika.store', $project->id) }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="verzija_br" value="{{ $verzija }}">
            <input type="hidden" name="dinamika_form" value="add">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Dodaj stavku dinamike</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="addStavkaClientError" class="alert alert-danger d-none" role="alert"></div>
                    @include('dinamika.panel.form', [
                        'stavka_id' => 'new_',
                        'hasWbsKodColumn' => $hasWbsKodColumn ?? false,
                        'canSeeWbs' => $canSeeWbs ?? false,
                        'canCreateKategorija' => $canEdit ?? false,
                    ])
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Posebna kaskada SAMO za Dodaj stavku (new_*) — ne deli handler sa Izmeni --}}
<script>
(function () {
    var URL_VRSTE = @json(url('/ajax/vrste-radova'));
    var URL_POZ = @json(url('/ajax/pozicije-radova'));
    var URL_POD = @json(url('/ajax/podpozicije-radova'));

    function el(id) { return document.getElementById(id); }

    function label(item) {
        var s = String((item && item.sifra) || '').trim();
        var n = String((item && (item.naziv || item.opis)) || '').trim();
        if (s && n) return s + ' - ' + n;
        return s || n || ('#' + ((item && item.id) || ''));
    }

    function resetSelect(sel, placeholder, disabled) {
        if (!sel) return;
        sel.innerHTML = '';
        var o = document.createElement('option');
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
            var o = document.createElement('option');
            o.value = String(item.id);
            o.textContent = label(item);
            if (selectedId != null && selectedId !== '' && String(selectedId) === String(item.id)) {
                o.selected = true;
            }
            sel.appendChild(o);
        });
        if (selectedId != null && selectedId !== '') sel.value = String(selectedId);
        sel.disabled = false;
    }

    function loadVrste(selectedId) {
        var g = el('new_grupa_radova_id');
        var v = el('new_vrsta_radova_id');
        var p = el('new_pozicija_radova_id');
        var pp = el('new_podpozicija_radova_id');
        if (!g || !v) return Promise.resolve();
        var grupaId = g.value || '';
        resetSelect(v, 'Izaberi vrstu...', !grupaId);
        resetSelect(p, 'Izaberi poziciju...', true);
        resetSelect(pp, 'Izaberi podpoziciju...', true);
        if (!grupaId) return Promise.resolve();
        return fetch(URL_VRSTE + '/' + encodeURIComponent(grupaId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                fillSelect(v, data, 'Izaberi vrstu...', selectedId || null);
            })
            .catch(function (err) { console.error('Dodaj: vrste', err); });
    }

    function loadPozicije(selectedId) {
        var v = el('new_vrsta_radova_id');
        var p = el('new_pozicija_radova_id');
        var pp = el('new_podpozicija_radova_id');
        if (!v || !p) return Promise.resolve();
        var vrstaId = v.value || '';
        resetSelect(p, 'Izaberi poziciju...', !vrstaId);
        resetSelect(pp, 'Izaberi podpoziciju...', true);
        if (!vrstaId) return Promise.resolve();
        return fetch(URL_POZ + '/' + encodeURIComponent(vrstaId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                fillSelect(p, data, 'Izaberi poziciju...', selectedId || null);
            })
            .catch(function (err) { console.error('Dodaj: pozicije', err); });
    }

    function loadPodpozicije(selectedId) {
        var p = el('new_pozicija_radova_id');
        var pp = el('new_podpozicija_radova_id');
        if (!p || !pp) return Promise.resolve();
        var pozId = p.value || '';
        resetSelect(pp, 'Izaberi podpoziciju...', !pozId);
        if (!pozId) return Promise.resolve();
        return fetch(URL_POD + '/' + encodeURIComponent(pozId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                fillSelect(pp, data, 'Izaberi podpoziciju...', selectedId || null);
            })
            .catch(function (err) { console.error('Dodaj: podpozicije', err); });
    }

    window.__dinAddFormCascade = {
        loadVrste: loadVrste,
        loadPozicije: loadPozicije,
        loadPodpozicije: loadPodpozicije,
        applySelection: function (item) {
            if (!item) return Promise.resolve();
            var g = el('new_grupa_radova_id');
            if (g && item.grupa_radova_id) g.value = String(item.grupa_radova_id);
            return loadVrste(item.vrsta_radova_id || null).then(function () {
                return loadPozicije(item.pozicija_radova_id || null);
            }).then(function () {
                return loadPodpozicije(item.podpozicija_radova_id || null);
            });
        }
    };

    function bindAddCascade() {
        var g = el('new_grupa_radova_id');
        var v = el('new_vrsta_radova_id');
        var p = el('new_pozicija_radova_id');
        if (!g) {
            console.warn('Dodaj form: new_grupa_radova_id nije pronađen');
            return;
        }
        if (g.dataset.addCascadeBound === '1') return;
        g.dataset.addCascadeBound = '1';

        g.addEventListener('change', function () { loadVrste(null); });
        if (v) v.addEventListener('change', function () { loadPozicije(null); });
        if (p) p.addEventListener('change', function () { loadPodpozicije(null); });

        var modal = el('addStavkaModal');
        if (modal) {
            modal.addEventListener('hidden.bs.modal', function () {
                var form = modal.querySelector('form');
                if (form) form.reset();
                resetSelect(el('new_vrsta_radova_id'), 'Izaberi vrstu...', true);
                resetSelect(el('new_pozicija_radova_id'), 'Izaberi poziciju...', true);
                resetSelect(el('new_podpozicija_radova_id'), 'Izaberi podpoziciju...', true);
            });
            var form = modal.querySelector('form');
            var search = el('new_kategorija_search');
            if (search) {
                search.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') ev.preventDefault();
                });
            }
            if (form) {
                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.addEventListener('click', function () {
                        var opis = el('new_opis_radova');
                        var q = search ? String(search.value || '').trim() : '';
                        if (opis && !String(opis.value || '').trim() && q) {
                            opis.value = q;
                        }
                    });
                }
                form.addEventListener('submit', function (ev) {
                    ['new_vrsta_radova_id', 'new_pozicija_radova_id', 'new_podpozicija_radova_id'].forEach(function (id) {
                        var s = el(id);
                        if (s) s.disabled = false;
                    });
                    var opis = el('new_opis_radova');
                    var q = search ? String(search.value || '').trim() : '';
                    if (opis && !String(opis.value || '').trim() && q) {
                        opis.value = q;
                    }
                    var grupa = el('new_grupa_radova_id');
                    var missing = [];
                    if (!grupa || !grupa.value) missing.push('grupu radova');
                    if (!opis || !String(opis.value || '').trim()) missing.push('opis radova');
                    var box = el('addStavkaClientError');
                    if (missing.length) {
                        ev.preventDefault();
                        if (box) {
                            box.textContent = 'Stavka nije sačuvana. Popunite ' + missing.join(' i ') + ', pa kliknite Sačuvaj.';
                            box.classList.remove('d-none');
                        }
                        var focusEl = (!grupa || !grupa.value) ? grupa : opis;
                        if (focusEl && focusEl.focus) focusEl.focus();
                        return;
                    }
                    if (box) box.classList.add('d-none');
                });
            }
            if (@json(old('dinamika_form') === 'add' && isset($errors) && $errors->any())) {
                if (window.bootstrap) {
                    window.bootstrap.Modal.getOrCreateInstance(modal).show();
                }
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindAddCascade);
    } else {
        bindAddCascade();
    }
})();
</script>

{{-- Kaskada za Izmeni (din-cat-* sa data-din-prefix) — bez new_ handlera --}}
<script>
(function ($) {
    if (!$) return;

    var URL_VRSTE = @json(url('/ajax/vrste-radova'));
    var URL_POZ = @json(url('/ajax/pozicije-radova'));
    var URL_POD = @json(url('/ajax/podpozicije-radova'));

    function dinLabel(item) {
        var sifra = String((item && item.sifra) || '').trim();
        var naziv = String((item && (item.naziv || item.opis)) || '').trim();
        if (sifra && naziv) return sifra + ' - ' + naziv;
        return sifra || naziv || ('#' + ((item && item.id) || ''));
    }

    function dinReset($sel, placeholder, disabled) {
        if (!$sel || !$sel.length) return;
        $sel.empty().append($('<option>', { value: '', text: placeholder }));
        $sel.prop('disabled', !!disabled).val('');
    }

    function dinFill($sel, items, placeholder, selectedId) {
        if (!$sel || !$sel.length) return;
        dinReset($sel, placeholder, false);
        (items || []).forEach(function (item) {
            var $opt = $('<option>', { value: String(item.id), text: dinLabel(item) });
            if (selectedId != null && selectedId !== '' && String(selectedId) === String(item.id)) {
                $opt.prop('selected', true);
            }
            $sel.append($opt);
        });
        if (selectedId != null && selectedId !== '') $sel.val(String(selectedId));
        $sel.prop('disabled', false);
    }

    function dinEls(prefix) {
        return {
            grupa: $('#' + prefix + 'grupa_radova_id'),
            vrsta: $('#' + prefix + 'vrsta_radova_id'),
            pozicija: $('#' + prefix + 'pozicija_radova_id'),
            pod: $('#' + prefix + 'podpozicija_radova_id')
        };
    }

    function dinLoadVrste(prefix, selectedId) {
        var e = dinEls(prefix);
        var grupaId = e.grupa.val() || '';
        dinReset(e.vrsta, 'Izaberi vrstu...', !grupaId);
        dinReset(e.pozicija, 'Izaberi poziciju...', true);
        dinReset(e.pod, 'Izaberi podpoziciju...', true);
        if (!grupaId) return $.Deferred().resolve().promise();
        return $.getJSON(URL_VRSTE + '/' + encodeURIComponent(grupaId))
            .done(function (data) {
                dinFill(e.vrsta, data, 'Izaberi vrstu...', selectedId || null);
            })
            .fail(function (xhr) {
                console.error('din cascade vrste', xhr && xhr.status);
            });
    }

    function dinLoadPozicije(prefix, selectedId) {
        var e = dinEls(prefix);
        var vrstaId = e.vrsta.val() || '';
        dinReset(e.pozicija, 'Izaberi poziciju...', !vrstaId);
        dinReset(e.pod, 'Izaberi podpoziciju...', true);
        if (!vrstaId) return $.Deferred().resolve().promise();
        return $.getJSON(URL_POZ + '/' + encodeURIComponent(vrstaId))
            .done(function (data) {
                dinFill(e.pozicija, data, 'Izaberi poziciju...', selectedId || null);
            })
            .fail(function (xhr) {
                console.error('din cascade pozicije', xhr && xhr.status);
            });
    }

    function dinLoadPodpozicije(prefix, selectedId) {
        var e = dinEls(prefix);
        var pozId = e.pozicija.val() || '';
        dinReset(e.pod, 'Izaberi podpoziciju...', !pozId);
        if (!pozId) return $.Deferred().resolve().promise();
        return $.getJSON(URL_POD + '/' + encodeURIComponent(pozId))
            .done(function (data) {
                dinFill(e.pod, data, 'Izaberi podpoziciju...', selectedId || null);
            })
            .fail(function (xhr) {
                console.error('din cascade podpozicije', xhr && xhr.status);
            });
    }

    window.__dinCascadeAjax = {
        onGrupa: function (prefix, selectedVrstaId) {
            return dinLoadVrste(prefix || 'new_', selectedVrstaId || null);
        },
        onVrsta: function (prefix, selectedPozId) {
            return dinLoadPozicije(prefix || 'new_', selectedPozId || null);
        },
        onPozicija: function (prefix, selectedPodId) {
            return dinLoadPodpozicije(prefix || 'new_', selectedPodId || null);
        },
        applySelection: function (prefix, item) {
            if (!item) return;
            // Dodaj forma ima svoj helper
            if (prefix === 'new_' && window.__dinAddFormCascade) {
                return window.__dinAddFormCascade.applySelection(item);
            }
            prefix = prefix || 'new_';
            var e = dinEls(prefix);
            if (item.grupa_radova_id) e.grupa.val(String(item.grupa_radova_id));
            return dinLoadVrste(prefix, item.vrsta_radova_id || null).then(function () {
                return dinLoadPozicije(prefix, item.pozicija_radova_id || null);
            }).then(function () {
                return dinLoadPodpozicije(prefix, item.podpozicija_radova_id || null);
            });
        }
    };

    window.__dinCascade = {
        onGrupa: function (prefix) { window.__dinCascadeAjax.onGrupa(prefix); },
        onVrsta: function (prefix) { window.__dinCascadeAjax.onVrsta(prefix); },
        onPozicija: function (prefix) { window.__dinCascadeAjax.onPozicija(prefix); }
    };
    window.__dinAddCascade = {
        onGrupa: function () {
            if (window.__dinAddFormCascade) window.__dinAddFormCascade.loadVrste(null);
        },
        onVrsta: function () {
            if (window.__dinAddFormCascade) window.__dinAddFormCascade.loadPozicije(null);
        },
        onPozicija: function () {
            if (window.__dinAddFormCascade) window.__dinAddFormCascade.loadPodpozicije(null);
        }
    };
    window.dinamikaApplyKategorijaFromSearch = function (prefix, item) {
        if (prefix === 'new_' && window.__dinAddFormCascade) {
            return window.__dinAddFormCascade.applySelection(item);
        }
        return window.__dinCascadeAjax.applySelection(prefix || 'new_', item);
    };

    // Samo Izmeni: prefix nije new_
    $(document).on('change', 'select.din-cat-grupa', function () {
        var prefix = this.getAttribute('data-din-prefix') || '';
        if (prefix === 'new_' || this.id === 'new_grupa_radova_id') return;
        dinLoadVrste(prefix, null);
    });
    $(document).on('change', 'select.din-cat-vrsta', function () {
        var prefix = this.getAttribute('data-din-prefix') || '';
        if (prefix === 'new_' || this.id === 'new_vrsta_radova_id') return;
        dinLoadPozicije(prefix, null);
    });
    $(document).on('change', 'select.din-cat-pozicija', function () {
        var prefix = this.getAttribute('data-din-prefix') || '';
        if (prefix === 'new_' || this.id === 'new_pozicija_radova_id') return;
        dinLoadPodpozicije(prefix, null);
    });

    $(document).on('submit', 'form.edit-stavka-form', function () {
        $(this).find('select.din-cat-vrsta, select.din-cat-pozicija, select.din-cat-podpozicija').prop('disabled', false);
    });
})(window.jQuery);
</script>

@endsection

@push('scripts')
<script type="application/json" id="din-vrste-data">{!! json_encode($vrste->map(function($v) { return ['id' => $v->id, 'grupa_radova_id' => $v->grupa_radova_id, 'sifra' => $v->sifra, 'naziv' => $v->naziv]; })->values(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script type="application/json" id="din-pozicije-data">{!! json_encode($pozicije->map(function($p) { return ['id' => $p->id, 'vrsta_radova_id' => $p->vrsta_radova_id, 'sifra' => $p->sifra, 'naziv' => $p->naziv]; })->values(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script type="application/json" id="din-podpozicije-data">{!! json_encode($podpozicije->map(function($p) { return ['id' => $p->id, 'pozicija_radova_id' => $p->pozicija_radova_id, 'sifra' => $p->sifra, 'naziv' => $p->naziv]; })->values(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script>
    // Localized numbers: DB/plain "10000.5" ili SR "10.000,5" / US "10,000.5"
    function parseLocalizedToPlain(val) {
        if (val === null || val === undefined) return '';
        if (typeof val === 'number' && Number.isFinite(val)) return String(val);
        val = String(val).trim();
        if (val === '') return '';
        val = val.replace(/\u00A0/g, '').replace(/\s/g, '');
        if (/^-?\d+(\.\d+)?$/.test(val)) {
            return val;
        }
        var hasComma = val.indexOf(',') !== -1;
        var hasDot = val.indexOf('.') !== -1;
        if (hasComma && hasDot) {
            if (val.lastIndexOf('.') > val.lastIndexOf(',')) {
                // US: 8,680.00
                val = val.replace(/,/g, '');
            } else {
                // EU: 8.680,00
                val = val.replace(/\./g, '').replace(/,/g, '.');
            }
        } else if (hasComma) {
            var parts = val.split(',');
            if (parts.length > 2 || (parts[1] && parts[1].length === 3 && parts[0].replace(/\D/g, '').length > 3)) {
                val = val.replace(/,/g, '');
            } else {
                val = val.replace(/,/g, '.');
            }
        } else if (hasDot) {
            var dparts = val.split('.');
            if (dparts.length > 2) {
                val = val.replace(/\./g, '');
            } else if (dparts[1] && dparts[1].length === 3 && dparts[0].replace(/\D/g, '').length <= 3) {
                // ambiguous 8.680 → thousands (SR)
                val = val.replace(/\./g, '');
            }
            // else 8680.5 — leave
        }
        val = val.replace(/[^0-9.\-]/g, '');
        return val;
    }

    function formatPlainToLocalized(val, maxDecimals) {
        if (val === null || val === undefined || val === '') return '';
        if (typeof maxDecimals !== 'number') maxDecimals = 3;
        var n = Number(parseLocalizedToPlain(val));
        if (isNaN(n)) return String(val);
        var s = n.toLocaleString('de-DE', {
            minimumFractionDigits: 0,
            maximumFractionDigits: maxDecimals
        });
        return s;
    }

    function formatKolicinaLikeOpis(val) {
        if (val === null || val === undefined || val === '') return '';
        var n = Number(parseLocalizedToPlain(val));
        if (isNaN(n)) return String(val);
        // isto kao Blade: number_format(..., 3, ',', '.') pa skini trailing nule
        var fixed = n.toFixed(3);
        var parts = fixed.split('.');
        var intPart = parts[0];
        var dec = parts[1].replace(/0+$/, '');
        var withThousands = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return dec ? (withThousands + ',' + dec) : withThousands;
    }

    function dinParseJsonEl(id) {
        try {
            var el = document.getElementById(id);
            if (!el) return [];
            return JSON.parse(el.textContent || '[]') || [];
        } catch (e) {
            console.error('dinParseJsonEl', id, e);
            return [];
        }
    }
    const VRSTE_DATA = dinParseJsonEl('din-vrste-data');
    const POZICIJE_DATA = dinParseJsonEl('din-pozicije-data');
    const PODPOZICIJE_DATA = dinParseJsonEl('din-podpozicije-data');

    // Kaskada kategorija je u inline skripti u content-u (window.__dinCascadeAjax).

    document.addEventListener('DOMContentLoaded', function() {
        (function () {
            var hid = {{ (int) ($highlightDinamikaId ?? 0) }};
            if (!hid) return;
            var row = document.getElementById('dinamika-stavka-' + hid);
            if (!row) return;
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        })();

        if (typeof bootstrap !== 'undefined' && bootstrap.Popover) {
            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }
            document.querySelectorAll('.js-dinamika-opis-popover').forEach(function (el) {
                new bootstrap.Popover(el, {
                    container: 'body',
                    trigger: 'focus',
                    placement: 'auto',
                    html: true,
                    sanitize: false,
                    title: 'Detalji aktivnosti',
                    content: function () {
                        var mapirana = el.getAttribute('data-pozicija-mapirana') === '1';
                        var oznaka = el.getAttribute('data-oznaka') || '—';
                        var html = '<div class="small text-start">'
                            + '<div class="mb-1"><strong>Opis:</strong> ' + escapeHtml(el.getAttribute('data-opis')) + '</div>'
                            + '<div><strong>JM:</strong> ' + escapeHtml(el.getAttribute('data-jm')) + '</div>'
                            + '<div><strong>Količina:</strong> ' + escapeHtml(el.getAttribute('data-kolicina')) + '</div>'
                            + '<div><strong>Početak IR:</strong> ' + escapeHtml(el.getAttribute('data-pocetak-ir')) + '</div>'
                            + '<div class="mb-2"><strong>Kraj IR:</strong> ' + escapeHtml(el.getAttribute('data-kraj-ir')) + '</div>'
                            + '<div class="border-top pt-2 mt-1"><strong>Izvor predmera</strong></div>'
                            + '<div>Draft: ' + escapeHtml(el.getAttribute('data-draft')) + '</div>'
                            + '<div>Sheet: ' + escapeHtml(el.getAttribute('data-sheet')) + '</div>'
                            + '<div>Oznaka: ' + escapeHtml(oznaka);
                        if (!mapirana && oznaka && oznaka !== '—') {
                            html += ' <span class="text-warning">(nije mapirana u kategoriju)</span>';
                        }
                        html += '</div></div>';
                        return html;
                    },
                });
            });

            document.querySelectorAll('.js-dinamika-napomene-popover').forEach(function (el) {
                new bootstrap.Popover(el, {
                    container: 'body',
                    trigger: 'focus',
                    placement: 'auto',
                    html: true,
                    sanitize: false,
                    title: 'Napomena (faza) / lokacija',
                    content: function () {
                        return '<div class="small text-start">'
                            + '<div class="mb-2"><strong>Napomena / faza:</strong><br>' + escapeHtml(el.getAttribute('data-napomene')).replace(/\n/g, '<br>') + '</div>'
                            + '<div><strong>Lokacija na objektu:</strong><br>' + escapeHtml(el.getAttribute('data-lokacija')).replace(/\n/g, '<br>') + '</div>'
                            + '</div>';
                    },
                });
            });

            document.querySelectorAll('.js-dinamika-izmene-popover').forEach(function (el) {
                new bootstrap.Popover(el, {
                    container: 'body',
                    trigger: 'click',
                    placement: 'left',
                    html: true,
                    sanitize: false,
                    title: 'Izmene',
                    content: function () {
                        var kreirao = el.getAttribute('data-kreirao') || '—';
                        var kreiraoAt = el.getAttribute('data-kreirao-at') || '';
                        var izmenio = el.getAttribute('data-izmenio') || '';
                        var izmenioAt = el.getAttribute('data-izmenio-at') || '';
                        var potvrdio = el.getAttribute('data-potvrdio') || '';
                        var potvrdioAt = el.getAttribute('data-potvrdio-at') || '';
                        var stavkaId = el.getAttribute('data-stavka-id') || '';
                        var html = '<div class="small text-start" style="min-width:180px;">'
                            + '<div class="mb-1"><span class="text-muted">Kreirao:</span> <strong>' + escapeHtml(kreirao) + '</strong>'
                            + (kreiraoAt ? '<div class="text-muted" style="font-size:11px;">' + escapeHtml(kreiraoAt) + '</div>' : '')
                            + '</div>';
                        if (izmenio) {
                            html += '<div class="mb-1"><span class="text-muted">Izmenio:</span> <strong>' + escapeHtml(izmenio) + '</strong>'
                                + (izmenioAt ? '<div class="text-muted" style="font-size:11px;">' + escapeHtml(izmenioAt) + '</div>' : '')
                                + '</div>';
                        }
                        if (potvrdio) {
                            html += '<div class="mb-1"><span class="text-muted">Potvrdio:</span> <strong>' + escapeHtml(potvrdio) + '</strong>'
                                + (potvrdioAt ? '<div class="text-muted" style="font-size:11px;">' + escapeHtml(potvrdioAt) + '</div>' : '')
                                + '</div>';
                        }
                        html += '<button type="button" class="btn btn-sm btn-link p-0 js-dinamika-stavka-history" data-stavka-id="'
                            + escapeHtml(stavkaId) + '"><i class="bi bi-clock-history"></i> Istorija izmena</button></div>';
                        return html;
                    },
                });
            });

            // Istorija dugme unutar popover-a (dinamički content)
            document.addEventListener('click', function (e) {
                var histBtn = e.target.closest('.popover .js-dinamika-stavka-history');
                if (!histBtn) return;
                e.preventDefault();
                e.stopPropagation();
                var sid = histBtn.getAttribute('data-stavka-id');
                if (sid && typeof loadDinamikaStavkaHistory === 'function') {
                    loadDinamikaStavkaHistory({{ $project->id }}, sid);
                }
            });
        }

        // format any localized-number inputs that have initial numeric values
        document.querySelectorAll('.localized-number').forEach(function(el) {
            if (el.value && el.value !== '') {
                el.value = formatPlainToLocalized(el.value);
            }

            // on focus - remove formatting for easier editing
            el.addEventListener('focus', function() {
                const plain = parseLocalizedToPlain(el.value);
                el.value = plain;
            });

            // on blur - format nicely
            el.addEventListener('blur', function() {
                el.value = formatPlainToLocalized(el.value);
            });
        });

        const AJAX_VRSTE_URL = @json(url('/ajax/vrste-radova'));
        const AJAX_POZICIJE_URL = @json(url('/ajax/pozicije-radova'));
        const AJAX_PODPOZICIJE_URL = @json(url('/ajax/podpozicije-radova'));

        function optionLabel(item) {
            const sifra = (item && item.sifra) ? String(item.sifra).trim() : '';
            const naziv = (item && (item.naziv || item.opis)) ? String(item.naziv || item.opis).trim() : '';
            if (sifra && naziv) return sifra + ' - ' + naziv;
            return sifra || naziv || ('#' + (item && item.id ? item.id : ''));
        }

        function resetSelect(sel, placeholder, disabled) {
            if (!sel) return;
            sel.innerHTML = '<option value="">' + placeholder + '</option>';
            sel.disabled = !!disabled;
            sel.value = '';
        }

        function fillSelectOptions(sel, items, selectedId, placeholder) {
            if (!sel) return;
            sel.innerHTML = '<option value="">' + placeholder + '</option>';
            (items || []).forEach(function(item) {
                const opt = document.createElement('option');
                opt.value = item.id;
                opt.textContent = optionLabel(item);
                if (selectedId && String(selectedId) === String(item.id)) opt.selected = true;
                sel.appendChild(opt);
            });
            if (selectedId) sel.value = String(selectedId);
        }

        function populateVrste(prefix, selectedId, triggerCascade) {
            if (triggerCascade === undefined) triggerCascade = true;
            const sel = document.getElementById(prefix + 'vrsta_radova_id');
            const grupaEl = document.getElementById(prefix + 'grupa_radova_id');
            const grupaId = grupaEl ? (grupaEl.value || '') : '';
            if (!sel) return Promise.resolve();

            resetSelect(sel, 'Izaberi vrstu...', !grupaId);
            // clear children immediately
            const clearChildren = function() {
                if (!triggerCascade) return Promise.resolve();
                return populatePozicije(prefix, null, true);
            };
            if (!grupaId) return clearChildren();

            return fetch(AJAX_VRSTE_URL + '/' + encodeURIComponent(grupaId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    sel.disabled = false;
                    fillSelectOptions(sel, data, selectedId, 'Izaberi vrstu...');
                    return clearChildren();
                })
                .catch(function(err) {
                    console.error('Greška pri učitavanju vrsta', err);
                    return clearChildren();
                });
        }

        function populatePozicije(prefix, selectedId, triggerCascade) {
            if (triggerCascade === undefined) triggerCascade = true;
            const sel = document.getElementById(prefix + 'pozicija_radova_id');
            const vrstaEl = document.getElementById(prefix + 'vrsta_radova_id');
            const vrstaId = vrstaEl ? (vrstaEl.value || '') : '';
            if (!sel) return Promise.resolve();

            resetSelect(sel, 'Izaberi poziciju...', !vrstaId);
            const clearChildren = function() {
                if (!triggerCascade) return Promise.resolve();
                return populatePodpozicije(prefix, null);
            };
            if (!vrstaId) return clearChildren();

            return fetch(AJAX_POZICIJE_URL + '/' + encodeURIComponent(vrstaId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    sel.disabled = false;
                    fillSelectOptions(sel, data, selectedId, 'Izaberi poziciju...');
                    return clearChildren();
                })
                .catch(function(err) {
                    console.error('Greška pri učitavanju pozicija', err);
                    return clearChildren();
                });
        }

        function populatePodpozicije(prefix, selectedId) {
            const sel = document.getElementById(prefix + 'podpozicija_radova_id');
            const pozicijaEl = document.getElementById(prefix + 'pozicija_radova_id');
            const pozicijaId = pozicijaEl ? (pozicijaEl.value || '') : '';
            if (!sel) return Promise.resolve();

            resetSelect(sel, 'Izaberi podpoziciju...', !pozicijaId);
            if (!pozicijaId) return Promise.resolve();

            return fetch(AJAX_PODPOZICIJE_URL + '/' + encodeURIComponent(pozicijaId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    sel.disabled = false;
                    fillSelectOptions(sel, data, selectedId, 'Izaberi podpoziciju...');
                })
                .catch(function(err) {
                    console.error('Greška pri učitavanju podpozicija', err);
                });
        }

        let dinamikaKategorijaCascadeLock = false;

        function applyKategorijaSelection(prefix, item) {
            if (!item) return Promise.resolve();
            if (typeof window.dinamikaApplyKategorijaFromSearch === 'function') {
                return Promise.resolve(window.dinamikaApplyKategorijaFromSearch(prefix, item));
            }

            const grupaEl = document.getElementById(prefix + 'grupa_radova_id');
            if (!grupaEl) return Promise.resolve();

            dinamikaKategorijaCascadeLock = true;
            if (item.grupa_radova_id) {
                grupaEl.value = String(item.grupa_radova_id);
            }

            return populateVrste(prefix, item.vrsta_radova_id || null, false)
                .then(function() {
                    return populatePozicije(prefix, item.pozicija_radova_id || null, false);
                })
                .then(function() {
                    return populatePodpozicije(prefix, item.podpozicija_radova_id || null);
                })
                .finally(function() {
                    dinamikaKategorijaCascadeLock = false;
                });
        }

        const kategorijaStoreUrl = @json(route('ajax.kategorije.store'));
        const nextSifraUrl = @json(route('kategorije.next_sifra'));
        const kategorijaCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        function canCreateKategorijaForPrefix(prefix) {
            return !!document.querySelector('.dinamika-nova-kategorija-toggle[data-prefix="' + prefix + '"]');
        }

        function updateNovaKategorijaHint(prefix) {
            const nivo = document.getElementById(prefix + 'nova_kat_nivo')?.value || 'pozicija';
            const hint = document.getElementById(prefix + 'nova_kat_hint');
            if (!hint) return;
            const texts = {
                grupa: 'Šifra se predlaže kao prva slobodna u šifarniku. Možete je izmeniti.',
                vrsta: 'Roditelj: izaberite grupu. Šifra je prva slobodna u toj grupi.',
                pozicija: 'Roditelj: izaberite grupu i vrstu. Šifra je prva slobodna u toj vrsti.',
                podpozicija: 'Roditelj: izaberite poziciju. Šifra je prva slobodna u toj poziciji.'
            };
            hint.textContent = texts[nivo] || texts.pozicija;
        }

        function suggestedNivo(prefix) {
            if (document.getElementById(prefix + 'pozicija_radova_id')?.value) return 'podpozicija';
            if (document.getElementById(prefix + 'vrsta_radova_id')?.value) return 'pozicija';
            if (document.getElementById(prefix + 'grupa_radova_id')?.value) return 'vrsta';
            return 'grupa';
        }

        function prefillNovaKategorijaSifra(prefix) {
            const sifraEl = document.getElementById(prefix + 'nova_kat_sifra');
            if (!sifraEl) return;
            if (sifraEl.dataset.userEdited === '1') return;

            const nivo = document.getElementById(prefix + 'nova_kat_nivo')?.value || 'pozicija';
            const grupaId = document.getElementById(prefix + 'grupa_radova_id')?.value || '';
            const vrstaId = document.getElementById(prefix + 'vrsta_radova_id')?.value || '';
            const pozId = document.getElementById(prefix + 'pozicija_radova_id')?.value || '';

            const params = new URLSearchParams({ level: nivo });
            if (nivo === 'vrsta') {
                if (!grupaId) {
                    sifraEl.value = '';
                    sifraEl.placeholder = 'prvo izaberite grupu';
                    return;
                }
                params.set('grupa_id', grupaId);
            } else if (nivo === 'pozicija') {
                if (!vrstaId) {
                    sifraEl.value = '';
                    sifraEl.placeholder = 'prvo izaberite vrstu';
                    return;
                }
                params.set('vrsta_id', vrstaId);
            } else if (nivo === 'podpozicija') {
                if (!pozId) {
                    sifraEl.value = '';
                    sifraEl.placeholder = 'prvo izaberite poziciju';
                    return;
                }
                params.set('pozicija_id', pozId);
            }

            sifraEl.placeholder = 'učitavam šifru…';
            fetch(nextSifraUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function(r) { return r.ok ? r.json() : null; })
                .then(function(data) {
                    if (sifraEl.dataset.userEdited === '1') return;
                    if (data && data.sifra) {
                        sifraEl.value = data.sifra;
                        sifraEl.placeholder = 'npr. 3.1.2';
                    } else {
                        sifraEl.placeholder = 'npr. 3.1.2';
                    }
                })
                .catch(function() {
                    sifraEl.placeholder = 'npr. 3.1.2';
                });
        }

        function openNovaKategorijaPanel(prefix, prefillNaziv) {
            const panel = document.getElementById(prefix + 'nova_kategorija_panel');
            if (!panel) return;
            panel.classList.remove('d-none');
            const nivoEl = document.getElementById(prefix + 'nova_kat_nivo');
            if (nivoEl && !nivoEl.dataset.userPicked) {
                nivoEl.value = suggestedNivo(prefix);
            }
            updateNovaKategorijaHint(prefix);
            const nazivEl = document.getElementById(prefix + 'nova_kat_naziv');
            if (nazivEl && prefillNaziv && !String(nazivEl.value || '').trim()) {
                nazivEl.value = prefillNaziv;
            }
            const sifraEl = document.getElementById(prefix + 'nova_kat_sifra');
            if (sifraEl) delete sifraEl.dataset.userEdited;
            prefillNovaKategorijaSifra(prefix);
            if (nazivEl) nazivEl.focus();
        }

        function toggleNovaKategorijaPanel(prefix) {
            const panel = document.getElementById(prefix + 'nova_kategorija_panel');
            if (!panel) return;
            const willOpen = panel.classList.contains('d-none');
            panel.classList.toggle('d-none');
            if (willOpen) {
                const searchInput = document.getElementById(prefix + 'kategorija_search');
                openNovaKategorijaPanel(prefix, searchInput ? searchInput.value.trim() : '');
            }
        }

        function showNovaKategorijaError(prefix, message) {
            const el = document.getElementById(prefix + 'nova_kat_error');
            if (!el) {
                alert(message);
                return;
            }
            el.textContent = message || '';
            el.classList.toggle('d-none', !message);
        }

        function ensureGrupaSelectOption(item) {
            if (!item || !item.grupa_radova_id || item.type !== 'grupa') return;
            const id = String(item.grupa_radova_id);
            const label = item.label || [item.sifra, item.naziv].filter(Boolean).join(' - ') || ('#' + id);
            document.querySelectorAll('select.din-cat-grupa').forEach(function(sel) {
                const exists = Array.prototype.some.call(sel.options, function(o) { return o.value === id; });
                if (exists) return;
                const opt = document.createElement('option');
                opt.value = id;
                opt.textContent = label;
                if (item.sifra) opt.setAttribute('data-sifra', item.sifra);
                sel.appendChild(opt);
            });
        }

        function saveNovaKategorija(prefix) {
            const nivo = (document.getElementById(prefix + 'nova_kat_nivo')?.value || '').trim();
            const naziv = (document.getElementById(prefix + 'nova_kat_naziv')?.value || '').trim();
            const sifra = (document.getElementById(prefix + 'nova_kat_sifra')?.value || '').trim();
            const grupaId = document.getElementById(prefix + 'grupa_radova_id')?.value || '';
            const vrstaId = document.getElementById(prefix + 'vrsta_radova_id')?.value || '';
            const pozId = document.getElementById(prefix + 'pozicija_radova_id')?.value || '';
            const jm = document.getElementById(prefix + 'jedinica_mere')?.value || '';
            const btn = document.querySelector('.dinamika-nova-kategorija-save[data-prefix="' + prefix + '"]');

            showNovaKategorijaError(prefix, '');
            if (!naziv) {
                showNovaKategorijaError(prefix, 'Unesite naziv nove kategorije.');
                return;
            }
            if (nivo === 'vrsta' && !grupaId) {
                showNovaKategorijaError(prefix, 'Izaberite grupu radova pre dodavanja vrste.');
                return;
            }
            if (nivo === 'pozicija' && !grupaId) {
                showNovaKategorijaError(prefix, 'Izaberite grupu (i po mogućstvu vrstu) pre dodavanja pozicije.');
                return;
            }
            if (nivo === 'podpozicija' && !pozId) {
                showNovaKategorijaError(prefix, 'Izaberite poziciju pre dodavanja podpozicije.');
                return;
            }

            if (btn) btn.disabled = true;
            fetch(kategorijaStoreUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': kategorijaCsrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    nivo: nivo,
                    naziv: naziv,
                    sifra: sifra || null,
                    grupa_radova_id: grupaId || null,
                    vrsta_radova_id: vrstaId || null,
                    pozicija_radova_id: pozId || null,
                    jedinica_mere: jm || null
                })
            })
                .then(function(r) { return r.json().then(function(data) { return { ok: r.ok, data: data }; }); })
                .then(function(res) {
                    const data = res.data || {};
                    if (!res.ok || data.ok === false) {
                        const firstError = data.errors ? Object.values(data.errors)[0] : null;
                        const msg = data.message || data.error || (Array.isArray(firstError) ? firstError[0] : firstError) || 'Kreiranje kategorije nije uspelo.';
                        throw new Error(msg);
                    }
                    const item = data.item || {};
                    ensureGrupaSelectOption(item);
                    return applyKategorijaSelection(prefix, item).then(function() {
                        const searchInput = document.getElementById(prefix + 'kategorija_search');
                        if (searchInput) searchInput.value = item.label || naziv;
                        const panel = document.getElementById(prefix + 'nova_kategorija_panel');
                        if (panel) panel.classList.add('d-none');
                        const nazivEl = document.getElementById(prefix + 'nova_kat_naziv');
                        const sifraEl = document.getElementById(prefix + 'nova_kat_sifra');
                        if (nazivEl) nazivEl.value = '';
                        if (sifraEl) sifraEl.value = '';
                    });
                })
                .catch(function(err) {
                    showNovaKategorijaError(prefix, err.message || String(err));
                })
                .finally(function() {
                    if (btn) btn.disabled = false;
                });
        }

        function initDinamikaKategorijaSearch(input) {
            if (!input || input.dataset.kategorijaSearchBound === '1') return;
            input.dataset.kategorijaSearchBound = '1';

            const prefix = input.dataset.prefix || '';
            const resultsEl = document.getElementById(prefix + 'kategorija_results');
            if (!resultsEl) return;

            let timer = null;
            const searchUrl = @json(route('ajax.search-kategorije'));

            if (resultsEl.dataset.kategorijaResultsBound !== '1') {
                resultsEl.dataset.kategorijaResultsBound = '1';
                resultsEl.addEventListener('mousedown', function(e) {
                    const cta = e.target.closest('.dinamika-kategorija-create-cta');
                    if (cta) {
                        e.preventDefault();
                        e.stopPropagation();
                        const q = decodeURIComponent(cta.dataset.query || '');
                        openNovaKategorijaPanel(cta.dataset.prefix || prefix, q);
                        resultsEl.innerHTML = '';
                        return;
                    }
                    const li = e.target.closest('li[data-kategorija-payload]');
                    if (!li) return;
                    e.preventDefault();
                    e.stopPropagation();
                    const searchInput = document.getElementById(resultsEl.id.replace(/kategorija_results$/, 'kategorija_search'));
                    const itemPrefix = searchInput ? (searchInput.dataset.prefix || '') : prefix;
                    try {
                        const item = JSON.parse(decodeURIComponent(li.dataset.kategorijaPayload));
                        applyKategorijaSelection(itemPrefix, item);
                        if (searchInput) searchInput.value = item.label || '';
                        resultsEl.innerHTML = '';
                    } catch (err) {
                        console.error('Kategorija selection error', err);
                    }
                });
            }

            input.addEventListener('input', function() {
                const q = this.value.trim();
                clearTimeout(timer);
                resultsEl.innerHTML = '';
                if (q.length < 1) return;

                timer = setTimeout(function() {
                    fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            resultsEl.innerHTML = '';
                            if (!data || !data.length) {
                                const empty = document.createElement('li');
                                empty.className = 'list-group-item text-muted small';
                                empty.textContent = 'Nema rezultata';
                                resultsEl.appendChild(empty);
                                if (canCreateKategorijaForPrefix(prefix)) {
                                    const cta = document.createElement('li');
                                    cta.className = 'list-group-item list-group-item-action small dinamika-kategorija-create-cta';
                                    cta.style.cursor = 'pointer';
                                    cta.dataset.prefix = prefix;
                                    cta.dataset.query = encodeURIComponent(q);
                                    cta.textContent = '+ Kreiraj novu kategoriju „' + q + '”';
                                    resultsEl.appendChild(cta);
                                }
                                return;
                            }
                            data.forEach(function(item) {
                                const li = document.createElement('li');
                                li.className = 'list-group-item list-group-item-action';
                                li.style.cursor = 'pointer';
                                li.dataset.kategorijaPayload = encodeURIComponent(JSON.stringify(item));
                                const typeLabel = item.type ? String(item.type).charAt(0).toUpperCase() + String(item.type).slice(1) : '';
                                li.innerHTML = '<div class="fw-semibold">' + (item.label || '') + '</div>'
                                    + (typeLabel ? '<div class="small text-muted">' + typeLabel + '</div>' : '');
                                resultsEl.appendChild(li);
                            });
                        })
                        .catch(function(err) {
                            console.error('Kategorija search error', err);
                        });
                }, 250);
            });
        }

        if (!window.__dinamikaNovaKategorijaBound) {
            window.__dinamikaNovaKategorijaBound = true;
            document.addEventListener('click', function(e) {
                const toggle = e.target.closest('.dinamika-nova-kategorija-toggle');
                if (toggle) {
                    e.preventDefault();
                    toggleNovaKategorijaPanel(toggle.dataset.prefix || '');
                    return;
                }
                const save = e.target.closest('.dinamika-nova-kategorija-save');
                if (save) {
                    e.preventDefault();
                    saveNovaKategorija(save.dataset.prefix || '');
                }
            });
            document.addEventListener('input', function(e) {
                if (e.target && e.target.id && e.target.id.endsWith('nova_kat_sifra')) {
                    e.target.dataset.userEdited = '1';
                }
            });
            document.addEventListener('change', function(e) {
                const t = e.target;
                if (!t) return;
                if (t.id && t.id.endsWith('nova_kat_nivo')) {
                    t.dataset.userPicked = '1';
                    const prefix = t.id.replace(/nova_kat_nivo$/, '');
                    const sifraEl = document.getElementById(prefix + 'nova_kat_sifra');
                    if (sifraEl) delete sifraEl.dataset.userEdited;
                    updateNovaKategorijaHint(prefix);
                    prefillNovaKategorijaSifra(prefix);
                    return;
                }
                const prefix = t.getAttribute('data-din-prefix');
                if (!prefix) return;
                if (!t.classList.contains('din-cat-grupa') && !t.classList.contains('din-cat-vrsta') && !t.classList.contains('din-cat-pozicija')) {
                    return;
                }
                const panel = document.getElementById(prefix + 'nova_kategorija_panel');
                if (!panel || panel.classList.contains('d-none')) return;
                const nivoEl = document.getElementById(prefix + 'nova_kat_nivo');
                if (nivoEl && !nivoEl.dataset.userPicked) {
                    nivoEl.value = suggestedNivo(prefix);
                }
                const sifraEl = document.getElementById(prefix + 'nova_kat_sifra');
                if (sifraEl) delete sifraEl.dataset.userEdited;
                updateNovaKategorijaHint(prefix);
                prefillNovaKategorijaSifra(prefix);
            });
        }

        if (!window.__dinamikaKategorijaOutsideBound) {
            window.__dinamikaKategorijaOutsideBound = true;
            document.addEventListener('mousedown', function(e) {
                if (e.target.closest('.dinamika-kategorija-search') || e.target.closest('.dinamika-kategorija-results')) {
                    return;
                }
                document.querySelectorAll('.dinamika-kategorija-results').forEach(function(el) {
                    el.innerHTML = '';
                });
            });
        }

        document.querySelectorAll('.dinamika-kategorija-search').forEach(function(input) {
            initDinamikaKategorijaSearch(input);
        });

        // Ensure forms normalize localized inputs before submit
        // Add form inside add modal
        const addForm = document.querySelector('#addStavkaModal form');
        if (addForm) {
            addForm.addEventListener('submit', function() {
                // Disabled selecti se ne šalju — omogući ih trenutno pred submit ako imaju vrednost
                ['new_vrsta_radova_id', 'new_pozicija_radova_id', 'new_podpozicija_radova_id'].forEach(function(id) {
                    const el = document.getElementById(id);
                    if (el && el.disabled && el.value) el.disabled = false;
                });
                addForm.querySelectorAll('.localized-number').forEach(function(i) {
                    i.value = parseLocalizedToPlain(i.value);
                });
            });
        }

        // Normalize localized inputs for all per-row edit forms
        document.querySelectorAll('.edit-stavka-form').forEach(function(form) {
            form.addEventListener('submit', function() {
                form.querySelectorAll('.localized-number').forEach(function(i) {
                    i.value = parseLocalizedToPlain(i.value);
                });
            });
        });

        // Bind per-row edit buttons to populate modal before showing
        document.querySelectorAll('button[data-bs-target^="#editStavkaModal-"]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                try { editStavkaFromDataset(btn); } catch (e) { console.error('editStavkaFromDataset bind error', e); }
            });
        });

        document.querySelectorAll('.js-dinamika-stavka-history').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const sid = btn.getAttribute('data-stavka-id');
                if (sid) loadDinamikaStavkaHistory({{ $project->id }}, sid);
            });
        });

        // Bind diff buttons
        document.querySelectorAll('.js-dinamika-diff').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const projectId = btn.getAttribute('data-project-id');
                const stavkaId = btn.getAttribute('data-stavka-id');
                loadDinamikaDiff(projectId, stavkaId);
            });
        });

        // Lokacija modal (privremeno isključeno)
    });

    document.getElementById('verzijaSelect').addEventListener('change', function() {
        const params = new URLSearchParams(window.location.search);
        params.set('verzija', this.value);
        window.location.href = '{{ route("dinamika.manage", $project->id) }}' + '?' + params.toString();
    });

    function createFirstVersion() {
        if (confirm('Da li želite da kreirate verziju 1 dinamike izvođenja?')) {
            window.location.href = '{{ route("dinamika.manage", $project->id) }}?verzija=1&create=true';
        }
    }

    // Lokacija/pin JS (privremeno isključeno)

    // Filter "vrsta" options by selected grupa
    document.addEventListener('DOMContentLoaded', function() {
        const grupaSel = document.getElementById('filter_grupa');
        const vrstaSel = document.getElementById('filter_vrsta');
        if (!grupaSel || !vrstaSel) return;

        const applyVrstaFilter = () => {
            const grupaId = grupaSel.value;
            Array.from(vrstaSel.options).forEach(opt => {
                if (!opt.value) return; // "Sve"
                const g = opt.getAttribute('data-grupa');
                opt.hidden = !!grupaId && String(g) !== String(grupaId);
            });
            const selected = vrstaSel.options[vrstaSel.selectedIndex];
            if (selected && selected.hidden) {
                vrstaSel.value = '';
            }
        };

        grupaSel.addEventListener('change', applyVrstaFilter);
        applyVrstaFilter();
    });

    function editStavkaFromDataset(el) {
        try {
            const id = el.getAttribute('data-id');
            const raw = el.getAttribute('data-item');
            let data = {};
            if (raw) {
                try {
                    data = JSON.parse(raw);
                } catch (e) {
                    console.error('parse data-item', e);
                }
            }
            // Fallback to individual data-* attributes if JSON is missing or incomplete
            try {
                const ensure = (key) => (data && data[key] !== undefined && data[key] !== null && data[key] !== '') || false;
                if (!data || Object.keys(data).length === 0) {
                    data = {};
                }
                if (!ensure('opis_radova')) data.opis_radova = el.getAttribute('data-opis') || data.opis_radova || '';
                if (!ensure('pocetak_ir')) data.pocetak_ir = el.getAttribute('data-pocetak') || data.pocetak_ir || null;
                if (!ensure('kraj_ir')) data.kraj_ir = el.getAttribute('data-kraj') || data.kraj_ir || null;
                if (!ensure('status_aktivnosti')) data.status_aktivnosti = el.getAttribute('data-status') || data.status_aktivnosti || '';
                if (!ensure('label')) data.label = el.getAttribute('data-label') || data.label || '';
                if (!ensure('jedinica_mere')) data.jedinica_mere = el.getAttribute('data-jedinica_mere') || data.jedinica_mere || '';
                if (!ensure('kolicina')) {
                    var dk = el.getAttribute('data-kolicina');
                    if (dk !== null && dk !== '') data.kolicina = dk;
                }
                if (!ensure('grupa_radova_id')) data.grupa_radova_id = el.getAttribute('data-grupa-id') || data.grupa_radova_id || null;
                if (!ensure('vrsta_radova_id')) data.vrsta_radova_id = el.getAttribute('data-vrsta-id') || data.vrsta_radova_id || null;
                if (!ensure('pozicija_radova_id')) data.pozicija_radova_id = el.getAttribute('data-pozicija-id') || data.pozicija_radova_id || null;
                if (!ensure('podpozicija_radova_id')) data.podpozicija_radova_id = el.getAttribute('data-podpozicija-id') || data.podpozicija_radova_id || null;
                if (!ensure('vrstaRadova') && el.getAttribute('data-vrsta-id')) {
                    data.vrstaRadova = data.vrstaRadova || {
                        id: el.getAttribute('data-vrsta-id') || null,
                        sifra: el.getAttribute('data-vrsta-sifra') || '',
                        naziv: el.getAttribute('data-vrsta-naziv') || ''
                    };
                }
            } catch (e) {
                console.error('fallback data-item attributes error', e);
            }

            return editStavka(id, data);
        } catch (e) {
            console.error('editStavkaFromDataset error', e);
        }
    }

    function editStavka(id, data) {
        try {
            const form = document.getElementById('editForm');
            if (form) form.action = '{{ route("dinamika.update", [$project->id, "ID"]) }}'.replace('ID', id);

            // Helper function to format date for input[type="date"]
            function formatDate(dateString) {
                if (!dateString) return '';
                // If input is an object (e.g., serialized Carbon) try to extract 'date'
                if (typeof dateString === 'object' && dateString !== null) {
                    if (dateString.date) dateString = dateString.date;
                    else if (dateString.original) dateString = dateString.original;
                    else dateString = String(dateString);
                }

                dateString = String(dateString).trim();
                if (!dateString) return '';

                // If already YYYY-MM-DD
                const isoDateMatch = dateString.match(/^\d{4}-\d{2}-\d{2}/);
                if (isoDateMatch) return isoDateMatch[0];

                // If contains space (e.g. '2024-08-01 00:00:00') take first token
                if (dateString.indexOf(' ') !== -1) {
                    const parts = dateString.split(' ');
                    if (/^\d{4}-\d{2}-\d{2}$/.test(parts[0])) return parts[0];
                }

                // If contains 'T' (ISO datetime)
                if (dateString.indexOf('T') !== -1) {
                    const parts = dateString.split('T');
                    if (/^\d{4}-\d{2}-\d{2}$/.test(parts[0])) return parts[0];
                }

                // Handle dd.mm.yyyy or d.m.Y formats
                const dm = dateString.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})/);
                if (dm) {
                    const d = dm[1].padStart(2, '0');
                    const m = dm[2].padStart(2, '0');
                    return `${dm[3]}-${m}-${d}`;
                }

                // Fallback to Date parsing
                const date = new Date(dateString);
                if (isNaN(date.getTime())) return '';
                return date.toISOString().split('T')[0];
            }

            // Ensure data is an object
            if (typeof data === 'string') {
                try {
                    data = JSON.parse(data);
                } catch (e) {
                    data = {};
                }
            }

            // Find modal and form for this specific row
            const modalEl = document.getElementById('editStavkaModal-' + id);
            const formEl = modalEl ? modalEl.querySelector('form') : null;

            // Helper to find input/select within this modal form by name or id suffix
            const findField = (name) => {
                if (!formEl) return null;
                let f = formEl.querySelector('[name="' + name + '"]');
                if (f) return f;
                // fallback to id ending with name (e.g., '123_grupa_radova_id')
                f = formEl.querySelector('[id$="_' + name + '"]');
                return f;
            };

            // Set text fields only when payload has them (inače ostavi Blade prefill)
            const setIfPresent = (name, value, transform) => {
                if (value === undefined || value === null) return;
                const field = findField(name);
                if (!field) return;
                field.value = transform ? transform(value) : String(value);
            };

            setIfPresent('sifra_ugovaranja', data?.sifra_ugovaranja);
            setIfPresent('wbs_kod', data?.wbs_kod);
            setIfPresent('opis_radova', data?.opis_radova);
            setIfPresent('napomene', data?.napomene);
            setIfPresent('jedinica_mere', data?.jedinica_mere);
            setIfPresent('kolicina', data?.kolicina, formatKolicinaLikeOpis);
            setIfPresent('trajanje', data?.trajanje);
            setIfPresent('msp_id', data?.msp_id);
            setIfPresent('prethodnici', data?.prethodnici);
            setIfPresent('naslednici', data?.naslednici);
            setIfPresent('planirana_vrednost_radova', data?.planirana_vrednost_radova, function (v) {
                return formatPlainToLocalized(v, 2);
            });
            setIfPresent('pocetak_ir', data?.pocetak_ir, formatDate);
            setIfPresent('kraj_ir', data?.kraj_ir, formatDate);
            setIfPresent('realni_pocetak', data?.realni_pocetak, formatDate);
            setIfPresent('realni_kraj', data?.realni_kraj, formatDate);

            const statusEl = findField('status_aktivnosti');
            if (statusEl && data?.status_aktivnosti !== undefined && data?.status_aktivnosti !== null) {
                const normalizeStatus = function (raw) {
                    const s = String(raw ?? '').trim().toLowerCase();
                    if (!s) return 'planirano';
                    if (['planirano', 'planirana', 'planiran'].includes(s)) return 'planirano';
                    if (['u_toku', 'u toku', 'utoku'].includes(s)) return 'u_toku';
                    if (['zavrseno', 'završeno', 'zavrsena', 'završena'].includes(s)) return 'zavrseno';
                    if (['odlozeno', 'odloženo', 'odlozena', 'odložena'].includes(s)) return 'odlozeno';
                    return ['planirano', 'u_toku', 'zavrseno', 'odlozeno'].includes(s) ? s : 'planirano';
                };
                const desired = normalizeStatus(data?.status_aktivnosti);
                Array.from(statusEl.options).forEach(function(opt) {
                    opt.selected = String(opt.value) === desired;
                });
                statusEl.value = desired;
                try { statusEl.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {}
            }
            const labelEl = findField('label');
            if (labelEl && data?.label !== undefined) {
                const desiredLabel = data?.label ?? '';
                let matched = false;
                Array.from(labelEl.options).forEach(function(opt) {
                    if (String(opt.value) === String(desiredLabel)) {
                        opt.selected = true; matched = true;
                    } else {
                        opt.selected = false;
                    }
                });
                if (!matched && desiredLabel) {
                    Array.from(labelEl.options).forEach(function(opt) {
                        if (String(opt.value).toLowerCase() === String(desiredLabel).toLowerCase()) opt.selected = true;
                    });
                }
                try { labelEl.dispatchEvent(new Event('change')); } catch (e) {}
            }
            setIfPresent('lokacija_na_objektu_opis', data?.lokacija_na_objektu_opis);
            const lokSlikaEl = findField('lokacija_na_objektu_slika');
            if (lokSlikaEl && data?.lokacija_na_objektu_slika !== undefined) {
                const wantedUrl = data?.lokacija_na_objektu_slika ?? '';
                if (wantedUrl && !Array.from(lokSlikaEl.options).some(o => o.value === wantedUrl)) {
                    const opt = document.createElement('option');
                    opt.value = wantedUrl;
                    opt.text = 'Trenutni plan (postojeći link)';
                    lokSlikaEl.appendChild(opt);
                }
                lokSlikaEl.value = wantedUrl;
            }
            setIfPresent('lokacija_pin_x', data?.lokacija_pin_x);
            setIfPresent('lokacija_pin_y', data?.lokacija_pin_y);

            // Kategorije: već su server-side selektovane; JS samo potvrdi vrednosti / cascade
            const grupaSel = findField('grupa_radova_id');
            if (grupaSel && data?.grupa_radova_id) {
                grupaSel.value = String(data.grupa_radova_id);
            }

            const vrstaSel = findField('vrsta_radova_id');
            if (vrstaSel && vrstaSel.tagName === 'SELECT') {
                vrstaSel.innerHTML = '<option value="">Izaberi vrstu...</option>';
                const grupaVal = grupaSel ? grupaSel.value : (data?.grupa_radova_id || '');
                VRSTE_DATA.forEach(function(v) {
                    if (!grupaVal || String(v.grupa_radova_id) === String(grupaVal)) {
                        const opt = document.createElement('option');
                        opt.value = v.id;
                        opt.text = v.sifra + ' - ' + v.naziv;
                        if (data?.vrsta_radova_id && String(data.vrsta_radova_id) === String(v.id)) opt.selected = true;
                        vrstaSel.appendChild(opt);
                    }
                });
                if (data?.vrsta_radova_id) vrstaSel.value = String(data.vrsta_radova_id);
            }

            const pozicijaSel = findField('pozicija_radova_id');
            if (pozicijaSel && pozicijaSel.tagName === 'SELECT') {
                pozicijaSel.innerHTML = '<option value="">Izaberi poziciju...</option>';
                const vrVal = (vrstaSel && vrstaSel.value) ? vrstaSel.value : (data?.vrsta_radova_id || '');
                POZICIJE_DATA.forEach(function(p) {
                    if (!vrVal || String(p.vrsta_radova_id) === String(vrVal)) {
                        const opt = document.createElement('option');
                        opt.value = p.id;
                        opt.text = p.sifra + ' - ' + p.naziv;
                        if (data?.pozicija_radova_id && String(data.pozicija_radova_id) === String(p.id)) opt.selected = true;
                        pozicijaSel.appendChild(opt);
                    }
                });
                if (data?.pozicija_radova_id) pozicijaSel.value = String(data.pozicija_radova_id);
            }

            const podSel = findField('podpozicija_radova_id');
            if (podSel && podSel.tagName === 'SELECT') {
                podSel.innerHTML = '<option value="">Izaberi podpoziciju...</option>';
                const pozVal = (pozicijaSel && pozicijaSel.value) ? pozicijaSel.value : (data?.pozicija_radova_id || '');
                PODPOZICIJE_DATA.forEach(function(p) {
                    if (!pozVal || String(p.pozicija_radova_id) === String(pozVal)) {
                        const opt = document.createElement('option');
                        opt.value = p.id;
                        opt.text = (p.sifra ? (p.sifra + ' - ') : '') + p.naziv;
                        if (data?.podpozicija_radova_id && String(data.podpozicija_radova_id) === String(p.id)) opt.selected = true;
                        podSel.appendChild(opt);
                    }
                });
                if (data?.podpozicija_radova_id) podSel.value = String(data.podpozicija_radova_id);
            }
        } catch (err) {
            console.error('editStavka error:', err);
        } finally {
            // Kategorije ostaju izmenjive (kaskada grupa→vrsta→pozicija→podpozicija)
            try {
                if (modalEl) new bootstrap.Modal(modalEl).show();
            } catch (e) {
                console.error(e);
            }
        }
    }

    function formatHistoryValue(v) {
        if (v === null || v === undefined || v === '') return '<span class="text-muted">—</span>';
        if (typeof v === 'object' && v !== null && v.label !== undefined) {
            return escapeHtml(String(v.label));
        }
        if (typeof v === 'boolean') return v ? 'Da' : 'Ne';
        return escapeHtml(String(v));
    }

    async function loadDinamikaStavkaHistory(projectId, stavkaId) {
        const meta = document.getElementById('dinamikaHistoryMeta');
        const list = document.getElementById('dinamikaHistoryList');
        if (!meta || !list) return;

        const modal = document.getElementById('dinamikaStavkaHistoryModal');
        if (modal && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }

        meta.textContent = 'Učitavam…';
        list.innerHTML = '<div class="text-muted">Učitavam istoriju…</div>';

        try {
            const urlTpl = @json(route('dinamika.stavka-history', ['project' => $project->id, 'dinamika' => 'DIN_ID']));
            const url = urlTpl.replace('DIN_ID', String(stavkaId));
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json().catch(() => ({}));

            if (!res.ok || !data.ok) {
                list.innerHTML = '<div class="alert alert-warning">Nije moguće učitati istoriju.</div>';
                return;
            }

            const s = data.stavka || {};
            meta.innerHTML = `<strong>${escapeHtml(s.opis || 'Stavka #' + s.id)}</strong> · v${escapeHtml(String(s.verzija_br ?? ''))} · #${escapeHtml(String(s.id))}`;

            const entries = Array.isArray(data.entries) ? data.entries : [];
            if (entries.length === 0) {
                list.innerHTML = '<p class="text-muted mb-0">Nema zabeleženih izmena.</p>';
                return;
            }

            const legacyBanner = data.legacy_fallback
                ? '<div class="alert alert-info small py-2">Detaljna istorija polja (staro/novo) vodi se od uvođenja audit loga. Ispod su osnovni podaci iz zapisa stavke (ko je kreirao/izmenio i kada).</div>'
                : '';

            list.innerHTML = legacyBanner + entries.map(function(entry) {
                const entryMeta = entry.meta || {};
                const isSynthetic = !!entryMeta.synthetic;
                const changes = Array.isArray(entry.changes) ? entry.changes : [];
                let changesHtml;
                if (changes.length > 0) {
                    changesHtml = `<table class="table table-sm table-bordered mb-0 mt-2">
                        <thead><tr><th>Polje</th><th>Staro</th><th>Novo</th></tr></thead>
                        <tbody>${changes.map(c => `<tr>
                            <td>${escapeHtml(c.label || c.field || '')}</td>
                            <td>${formatHistoryValue(c.old)}</td>
                            <td>${formatHistoryValue(c.new)}</td>
                        </tr>`).join('')}</tbody></table>`;
                } else if (isSynthetic) {
                    changesHtml = '<div class="small text-muted mt-1">Osnovni zapis — detalji izmena po poljima nisu bili praćeni u tom trenutku.</div>';
                } else {
                    changesHtml = '<div class="small text-muted">Bez detalja polja (npr. kopija verzije).</div>';
                }

                const snap = entry.snapshot || {};
                const snapParts = [];
                if (snap.label) snapParts.push('Label: ' + snap.label);
                if (snap.status_aktivnosti) snapParts.push('Status: ' + snap.status_aktivnosti);
                if (snap.pocetak_ir) snapParts.push('Plan početak: ' + snap.pocetak_ir);
                if (snap.kraj_ir) snapParts.push('Plan kraj: ' + snap.kraj_ir);
                if (snap.realni_pocetak) snapParts.push('Realni početak: ' + snap.realni_pocetak);
                if (snap.realni_kraj) snapParts.push('Realni kraj: ' + snap.realni_kraj);
                const snapDates = snapParts.join(' · ');

                const predecessorNote = entryMeta.from_predecessor_id
                    ? `<div class="small text-muted">Iz prethodne verzije stavke (#${escapeHtml(String(entryMeta.from_predecessor_id))})</div>`
                    : '';

                return `<div class="border rounded p-2 mb-2">
                    <div class="d-flex justify-content-between flex-wrap gap-1">
                        <span class="badge bg-secondary">${escapeHtml(entry.action_label || entry.action || '')}</span>
                        <span class="small text-muted">${escapeHtml(entry.at || '')}</span>
                    </div>
                    <div class="small mt-1"><strong>${escapeHtml(entry.user || 'Sistem')}</strong></div>
                    ${predecessorNote}
                    ${snapDates ? `<div class="small text-muted mt-1">Stanje: ${escapeHtml(snapDates)}</div>` : ''}
                    ${changesHtml}
                </div>`;
            }).join('');
        } catch (e) {
            list.innerHTML = `<div class="alert alert-danger">${escapeHtml(e?.message || String(e))}</div>`;
        }
    }

    async function loadDinamikaDiff(projectId, stavkaId) {
        const tbody = document.getElementById('dinamikaDiffTbody');
        const meta = document.getElementById('dinamikaDiffMeta');
        const alertBox = document.getElementById('dinamikaDiffAlert');
        if (!tbody || !meta || !alertBox) return;

        meta.textContent = `Učitavam… (stavka #${stavkaId})`;
        alertBox.innerHTML = '';
        tbody.innerHTML = '<tr><td colspan="3" class="text-muted">Učitavam razlike…</td></tr>';

        try {
            const urlTpl = @json(route('dinamika.diff', ['project' => $project->id, 'dinamika' => 'DIN_ID']));
            const url = urlTpl.replace('DIN_ID', String(stavkaId));
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json().catch(() => ({}));

            if (!res.ok || !data.ok) {
                const msg = data.message || ('Greška pri učitavanju diff-a (HTTP ' + res.status + ').');
                alertBox.innerHTML = `<div class="alert alert-warning mb-2">${escapeHtml(msg)}</div>`;
                tbody.innerHTML = '<tr><td colspan="3" class="text-muted">Nema podataka za prikaz.</td></tr>';
                meta.textContent = `Stavka #${stavkaId}`;
                return;
            }

            meta.textContent = `Pre: #${data.previous.id} (v${data.previous.verzija_br}) → Posle: #${data.current.id} (v${data.current.verzija_br})`;

            const diffs = Array.isArray(data.diffs) ? data.diffs : [];
            if (diffs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-muted">Nema razlika (označeno kao izmenjeno, ali polja su ista).</td></tr>';
                return;
            }

            tbody.innerHTML = diffs.map(d => {
                const oldVal = d.old === null || d.old === undefined || d.old === '' ? '<span class="text-muted">-</span>' : escapeHtml(String(d.old));
                const newVal = d.new === null || d.new === undefined || d.new === '' ? '<span class="text-muted">-</span>' : escapeHtml(String(d.new));
                return `<tr>
                    <td><strong>${escapeHtml(d.label || d.key || '')}</strong></td>
                    <td>${oldVal}</td>
                    <td>${newVal}</td>
                </tr>`;
            }).join('');
        } catch (e) {
            alertBox.innerHTML = `<div class="alert alert-danger mb-2">Greška: ${escapeHtml(e?.message || String(e))}</div>`;
            tbody.innerHTML = '<tr><td colspan="3" class="text-muted">Nema podataka za prikaz.</td></tr>';
            meta.textContent = `Stavka #${stavkaId}`;
        }
    }

    function escapeHtml(str) {
        return String(str)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    const mailKomBase = @json(route('projects.communication.mail', $project));

    function navigateToKomMailFromDinamika(opts) {
        const requireChecked = !!(opts && opts.requireChecked);
        const fallbackId = opts && opts.fallbackId ? String(opts.fallbackId) : '';
        const checked = Array.from(document.querySelectorAll('.js-mail-pick-din:checked')).map(cb => cb.value);
        const u = new URL(mailKomBase, window.location.origin);
        if (checked.length) {
            u.searchParams.set('dinamika_ids', checked.join(','));
        } else if (fallbackId) {
            u.searchParams.set('dinamika_id', fallbackId);
        } else if (requireChecked) {
            alert('Označite bar jednu stavku u prvoj koloni tabele.');
            return;
        }
        window.location.href = u.toString();
    }

    document.getElementById('btnMailKomIzabrano')?.addEventListener('click', function () {
        navigateToKomMailFromDinamika({ requireChecked: true });
    });
    document.querySelectorAll('.js-mail-upit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            navigateToKomMailFromDinamika({ fallbackId: this.getAttribute('data-stavka-id') || '' });
        });
    });
    document.getElementById('btnPosaljiUpitPonudu')?.addEventListener('click', function () {
        const checked = Array.from(document.querySelectorAll('.js-upit-ponuda-pick:checked')).map(cb => cb.value);
        if (!checked.length) {
            alert('Označite stavke čekboksom „Za upit“, pa otvorite formu.');
            return;
        }
        const u = new URL(@json(route('projects.sendUpitPonuda', $project)), window.location.origin);
        u.searchParams.set('dinamika_ids', checked.join(','));
        window.location.href = u.toString();
    });
    const pickAll = document.getElementById('js-mail-pick-din-all');
    const pickRows = () => document.querySelectorAll('.js-mail-pick-din');
    pickAll?.addEventListener('change', function () {
        pickRows().forEach(cb => { cb.checked = pickAll.checked; });
    });
    pickRows().forEach(cb => {
        cb.addEventListener('change', function () {
            const rows = Array.from(pickRows());
            if (pickAll) pickAll.checked = rows.length > 0 && rows.every(r => r.checked);
        });
    });

    // Lokacija/pin handlers (privremeno isključeno)
</script>
<script>
(function () {
    const urlTpl = @json(route('dinamika.delay-impact', ['project' => $project->id, 'dinamika' => 'DIN_ID']));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function daysLate(real, plan) {
        if (!real || !plan) return 0;
        const a = Date.parse(real + 'T00:00:00');
        const b = Date.parse(plan + 'T00:00:00');
        if (!Number.isFinite(a) || !Number.isFinite(b) || a <= b) return 0;
        return Math.round((a - b) / 86400000);
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function stavkaIdFromForm(form) {
        const m = String(form.action || '').match(/stavka\/(\d+)/);
        return m ? m[1] : '';
    }

    function editModalFromForm(form) {
        return form ? form.closest('.modal') : null;
    }

    function resetDelayStep(form) {
        const modal = editModalFromForm(form);
        if (!modal) return;
        modal.querySelector('.js-dinamika-edit-step-1')?.classList.remove('d-none');
        modal.querySelector('.js-dinamika-edit-step-2')?.classList.add('d-none');
        modal.querySelector('.js-dinamika-edit-step-1-footer')?.classList.remove('d-none');
        modal.querySelector('.js-dinamika-edit-step-2-footer')?.classList.add('d-none');
        const titleSpan = modal.querySelector('.modal-title span');
        if (titleSpan && modal.dataset.origTitle) {
            titleSpan.textContent = modal.dataset.origTitle;
        }
        if (form) {
            delete form.dataset.delayConfirmed;
        }
    }

    function showDelayStep(form, leadHtml, rows) {
        const modal = editModalFromForm(form);
        if (!modal) return;
        const lead = modal.querySelector('.js-dinamika-delay-lead');
        const body = modal.querySelector('.js-dinamika-delay-body');
        if (!lead || !body) return;

        const titleSpan = modal.querySelector('.modal-title span');
        if (titleSpan) {
            if (!modal.dataset.origTitle) {
                modal.dataset.origTitle = titleSpan.textContent.trim();
            }
            titleSpan.textContent = 'Kašnjenje realizacije — nasledne aktivnosti';
        }

        lead.innerHTML = leadHtml;
        body.innerHTML = rows.map(function (row) {
            const veza = escapeHtml(row.type || 'FS') + (row.lag_days ? ((row.lag_days > 0 ? '+' : '') + row.lag_days + 'd') : '');
            const direktno = row.direct ? '' : '<div class="small text-muted">preko lanca</div>';
            const kat = row.kategorija ? '<div class="small text-muted">' + escapeHtml(row.kategorija) + '</div>' : '';
            return '<tr>'
                + '<td>' + escapeHtml(row.label || '') + kat + direktno + '</td>'
                + '<td>' + veza + '</td>'
                + '<td>' + escapeHtml((row.plan_start || '—') + ' – ' + (row.plan_end || '—')) + '</td>'
                + '<td>' + escapeHtml((row.estimated_start || '—') + ' – ' + (row.estimated_end || '—')) + '</td>'
                + '<td class="text-end text-danger fw-semibold">+' + escapeHtml(String(row.delay_days || 0)) + 'd</td>'
                + '</tr>';
        }).join('');

        modal.querySelector('.js-dinamika-edit-step-1')?.classList.add('d-none');
        modal.querySelector('.js-dinamika-edit-step-2')?.classList.remove('d-none');
        modal.querySelector('.js-dinamika-edit-step-1-footer')?.classList.add('d-none');
        modal.querySelector('.js-dinamika-edit-step-2-footer')?.classList.remove('d-none');
    }

    document.addEventListener('click', function (e) {
        const backBtn = e.target.closest('.js-dinamika-delay-back');
        if (backBtn) {
            const form = backBtn.closest('form.edit-stavka-form');
            if (form) resetDelayStep(form);
            return;
        }
        const confirmBtn = e.target.closest('.js-dinamika-delay-confirm');
        if (!confirmBtn) return;
        const form = confirmBtn.closest('form.edit-stavka-form');
        if (!form) return;
        form.dataset.delayConfirmed = '1';
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    });

    document.querySelectorAll('[id^="editStavkaModal-"]').forEach(function (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            const form = modalEl.querySelector('form.edit-stavka-form');
            resetDelayStep(form);
        });
    });

    function addDaysYmd(ymd, days) {
        const parts = String(ymd).split('-').map(Number);
        if (parts.length < 3 || parts.some(function (n) { return !Number.isFinite(n); })) return '';
        const dt = new Date(parts[0], parts[1] - 1, parts[2]);
        dt.setDate(dt.getDate() + days);
        const mm = String(dt.getMonth() + 1).padStart(2, '0');
        const dd = String(dt.getDate()).padStart(2, '0');
        return dt.getFullYear() + '-' + mm + '-' + dd;
    }

    function durationDaysFromForm(form) {
        const planStart = form.querySelector('[name="pocetak_ir"]')?.value || '';
        const planEnd = form.querySelector('[name="kraj_ir"]')?.value || '';
        if (planStart && planEnd) {
            const a = Date.parse(planStart + 'T00:00:00');
            const b = Date.parse(planEnd + 'T00:00:00');
            if (Number.isFinite(a) && Number.isFinite(b) && b >= a) {
                return Math.round((b - a) / 86400000);
            }
        }
        const m = String(form.querySelector('[name="trajanje"]')?.value || '').match(/(\d+)/);
        return m ? parseInt(m[1], 10) : null;
    }

    function fillRealEndFromDuration(form) {
        const startEl = form.querySelector('[name="realni_pocetak"]');
        const endEl = form.querySelector('[name="realni_kraj"]');
        if (!startEl || !endEl) return;
        if (!startEl.value) return;
        if (endEl.value && endEl.dataset.auto !== '1') return;
        const days = durationDaysFromForm(form);
        if (days == null || days < 0) return;
        const ymd = addDaysYmd(startEl.value, days);
        if (!ymd) return;
        endEl.value = ymd;
        endEl.dataset.auto = '1';
    }

    document.querySelectorAll('form.edit-stavka-form, #addStavkaModal form').forEach(function (form) {
        const startEl = form.querySelector('[name="realni_pocetak"]');
        const endEl = form.querySelector('[name="realni_kraj"]');
        if (!startEl || !endEl) return;
        function onEndManual() {
            endEl.dataset.auto = endEl.value ? '' : '1';
            if (!endEl.value) fillRealEndFromDuration(form);
        }
        endEl.addEventListener('input', onEndManual);
        endEl.addEventListener('change', onEndManual);
        ['input', 'change'].forEach(function (ev) {
            startEl.addEventListener(ev, function () { fillRealEndFromDuration(form); });
            form.querySelector('[name="pocetak_ir"]')?.addEventListener(ev, function () { fillRealEndFromDuration(form); });
            form.querySelector('[name="kraj_ir"]')?.addEventListener(ev, function () { fillRealEndFromDuration(form); });
            form.querySelector('[name="trajanje"]')?.addEventListener(ev, function () { fillRealEndFromDuration(form); });
        });
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.querySelector('[name="realni_pocetak"]') && form.querySelector('[name="realni_kraj"]')) {
            fillRealEndFromDuration(form);
        }
        if (!form.classList.contains('edit-stavka-form')) return;
        if (form.dataset.delayConfirmed === '1') return;

        const realStart = form.querySelector('[name="realni_pocetak"]')?.value || '';
        const realEnd = form.querySelector('[name="realni_kraj"]')?.value || '';
        const planStart = form.querySelector('[name="pocetak_ir"]')?.value || '';
        const planEnd = form.querySelector('[name="kraj_ir"]')?.value || '';
        if (daysLate(realStart, planStart) <= 0 && daysLate(realEnd, planEnd) <= 0) return;

        const stavkaId = stavkaIdFromForm(form);
        if (!stavkaId) return;

        e.preventDefault();
        e.stopPropagation();

        const url = String(urlTpl).replace('DIN_ID', String(stavkaId));
        fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                realni_pocetak: realStart || null,
                realni_kraj: realEnd || null,
            }),
        }).then(function (res) { return res.json().catch(function () { return {}; }); })
          .catch(function () { return {}; })
          .then(function (data) {
            const affected = Array.isArray(data?.affected) ? data.affected : [];
            if (!data?.ok || !data.delayed || affected.length === 0) {
                form.dataset.delayConfirmed = '1';
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.submit();
                return;
            }
            const parts = [];
            if (data.start_delay_days > 0) parts.push('početak +' + data.start_delay_days + 'd');
            if (data.end_delay_days > 0) parts.push('kraj +' + data.end_delay_days + 'd');
            const src = data.source_label ? escapeHtml(data.source_label) : 'ova stavka';
            showDelayStep(
                form,
                'Realizacija stavke <strong>' + src + '</strong> kasni (' + parts.join(', ') + '). '
                + 'Sledeće nasledne aktivnosti imaju je kao prethodnu aktivnost — pomeriće se planirani i postojeći realni datumi:',
                affected
            );
          })
          .catch(function () {
            form.dataset.delayConfirmed = '1';
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
          });
    }, true);
})();
</script>
@endpush
