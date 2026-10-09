@php
    $accordionChild = !empty($accordionChild);
    $accordionGroupId = $accordionGroupId ?? null;
    $pocetakDate = \Carbon\Carbon::parse($item->pocetak_ir);
    $krajDate = \Carbon\Carbon::parse($item->kraj_ir);
    $trajanje = $pocetakDate->diffInDays($krajDate);

    $leftPercent = ($minDate->diffInDays($pocetakDate, false) / $totalDays) * 100;
    $widthPercent = ($trajanje / $totalDays) * 100;
    $color = $colors[$index % count($colors)];

    // Planirana verzija (poslednja importovana)
    $hasPlanirano = $item->planirana_verzija != null;
    $planiraniPocetak = null;
    $planiraniKraj = null;
    $planiraniLeftPercent = 0;
    $planiraniWidthPercent = 0;

    if ($hasPlanirano) {
        $planiraniPocetak = \Carbon\Carbon::parse($item->planirana_verzija['pocetak_ir']);
        $planiraniKraj = \Carbon\Carbon::parse($item->planirana_verzija['kraj_ir']);
        $planiraniTrajanje = $planiraniPocetak->diffInDays($planiraniKraj);
        $planiraniLeftPercent = ($minDate->diffInDays($planiraniPocetak, false) / $totalDays) * 100;
        $planiraniWidthPercent = ($planiraniTrajanje / $totalDays) * 100;
    }

    // Realna verzija (stvarni datumi)
    $hasRealno = $item->realna_verzija != null;
    $realniPocetak = null;
    $realniKraj = null;
    $realniLeftPercent = 0;
    $realniWidthPercent = 0;

    if ($hasRealno) {
        $realniPocetak = \Carbon\Carbon::parse($item->realna_verzija['realni_pocetak']);
        $realniKraj = \Carbon\Carbon::parse($item->realna_verzija['realni_kraj']);
        $realniTrajanje = $realniPocetak->diffInDays($realniKraj);
        $realniLeftPercent = ($minDate->diffInDays($realniPocetak, false) / $totalDays) * 100;
        $realniWidthPercent = ($realniTrajanje / $totalDays) * 100;
    }

    // Izračunaj odstupanja
    $odstupanjePocetka = null;
    $odstupanjeKraja = null;
    if ($hasPlanirano && $hasRealno) {
        $odstupanjePocetka = $realniPocetak->diffInDays($planiraniPocetak, false);
        $odstupanjeKraja = $realniKraj->diffInDays($planiraniKraj, false);
    }

    // Poslednje pomeranje planiranih / realnih datuma (ghost traka)
    $pomeranjePlan = is_array($item->pomeranje_plan ?? null) ? $item->pomeranje_plan : null;
    $hasPomeranjePlan = $pomeranjePlan
        && !empty($pomeranjePlan['from_pocetak'])
        && !empty($pomeranjePlan['from_kraj'])
        && !empty($pomeranjePlan['to_pocetak'])
        && !empty($pomeranjePlan['to_kraj']);
    $pomeranjeFromPocetak = null;
    $pomeranjeFromKraj = null;
    $pomeranjeToPocetak = null;
    $pomeranjeToKraj = null;
    $pomeranjeFromLeft = 0;
    $pomeranjeFromWidth = 0;
    $pomeranjeToLeft = 0;
    $pomeranjeToWidth = 0;
    $pomeranjeDeltaStart = null;
    if ($hasPomeranjePlan) {
        $pomeranjeFromPocetak = \Carbon\Carbon::parse($pomeranjePlan['from_pocetak']);
        $pomeranjeFromKraj = \Carbon\Carbon::parse($pomeranjePlan['from_kraj']);
        $pomeranjeToPocetak = \Carbon\Carbon::parse($pomeranjePlan['to_pocetak']);
        $pomeranjeToKraj = \Carbon\Carbon::parse($pomeranjePlan['to_kraj']);
        $pomeranjeFromTrajanje = max(0, $pomeranjeFromPocetak->diffInDays($pomeranjeFromKraj));
        $pomeranjeToTrajanje = max(0, $pomeranjeToPocetak->diffInDays($pomeranjeToKraj));
        $pomeranjeFromLeft = ($minDate->diffInDays($pomeranjeFromPocetak, false) / $totalDays) * 100;
        $pomeranjeFromWidth = ($pomeranjeFromTrajanje / $totalDays) * 100;
        $pomeranjeToLeft = ($minDate->diffInDays($pomeranjeToPocetak, false) / $totalDays) * 100;
        $pomeranjeToWidth = ($pomeranjeToTrajanje / $totalDays) * 100;
        $pomeranjeDeltaStart = $pomeranjeFromPocetak->diffInDays($pomeranjeToPocetak, false);
    }

    $pomeranjeRealno = is_array($item->pomeranje_realno ?? null) ? $item->pomeranje_realno : null;
    $hasPomeranjeRealno = $pomeranjeRealno
        && !empty($pomeranjeRealno['from_pocetak'])
        && !empty($pomeranjeRealno['from_kraj'])
        && !empty($pomeranjeRealno['to_pocetak'])
        && !empty($pomeranjeRealno['to_kraj']);
    $pomeranjeRealFromLeft = 0;
    $pomeranjeRealFromWidth = 0;
    if ($hasPomeranjeRealno) {
        $prFromP = \Carbon\Carbon::parse($pomeranjeRealno['from_pocetak']);
        $prFromK = \Carbon\Carbon::parse($pomeranjeRealno['from_kraj']);
        $prFromTrajanje = max(0, $prFromP->diffInDays($prFromK));
        $pomeranjeRealFromLeft = ($minDate->diffInDays($prFromP, false) / $totalDays) * 100;
        $pomeranjeRealFromWidth = ($prFromTrajanje / $totalDays) * 100;
    }

    $showPomeranjeLane = $hasPomeranjePlan || $hasPomeranjeRealno;

    $normalizeGanttPeer = function ($p) {
        if (is_array($p)) {
            return [
                'label' => trim((string) ($p['label'] ?? '')),
                'plan_id' => ! empty($p['plan_id']) ? (int) $p['plan_id'] : null,
            ];
        }

        return ['label' => trim((string) $p), 'plan_id' => null];
    };
    $ganttPred = collect($item->gantt_prethodnici ?? [])->map($normalizeGanttPeer)->filter(fn ($p) => $p['label'] !== '')->values()->all();
    $ganttSucc = collect($item->gantt_naslednici ?? [])->map($normalizeGanttPeer)->filter(fn ($p) => $p['label'] !== '')->values()->all();
    $ganttPredLabels = array_column($ganttPred, 'label');
    $ganttSuccLabels = array_column($ganttSucc, 'label');
    $ganttVisakNotes = is_array($item->gantt_kolicina_kontrola ?? null)
        ? array_values(array_filter($item->gantt_kolicina_kontrola['visak_napomene'] ?? []))
        : [];

    // Popup source (napomena/STOP) iz dinamike
    $src = $item->odstupanje_source ?? null;
    $srcLabel = is_array($src) ? ($src['label'] ?? null) : null;
    $srcNapomena = is_array($src) ? ($src['napomene'] ?? null) : null;
    $srcVer = is_array($src) ? ($src['verzija_br'] ?? null) : null;
    if ($srcNapomena === null && $hasPomeranjePlan) {
        $srcNapomena = $pomeranjePlan['napomene'] ?? null;
        $srcVer = $srcVer ?? ($pomeranjePlan['verzija_br'] ?? null);
    }
@endphp
<tr id="gantt-plan-{{ $item->id }}"
    data-prethodne="{{ e(json_encode($ganttPred, JSON_UNESCAPED_UNICODE)) }}"
    data-nasledne="{{ e(json_encode($ganttSucc, JSON_UNESCAPED_UNICODE)) }}"
    data-kolicina-napomene="{{ e(json_encode($ganttVisakNotes, JSON_UNESCAPED_UNICODE)) }}"
    @if($accordionChild) class="gantt-grupa-child" data-gantt-grupa="{{ $accordionGroupId }}" @endif>
                                        <td style="position: sticky; left: 0; background: {{ $accordionChild ? '#fafbfc' : 'white' }}; z-index: 5; color: #333;{{ $accordionChild ? ' padding-left: 1.25rem;' : '' }}">
                                            @if($accordionChild)
                                                <span class="text-muted me-1">↳</span>
                                                <strong style="color: #333;">
                                                    {{ $item->pozicijaRadova->naziv ?? ($item->vrstaRadova->naziv ?? ($item->opis ?: ('PU #'.$item->id))) }}
                                                </strong>
                                                <div class="small text-muted">{{ $item->grupaRadova->naziv ?? '' }}</div>
                                            @else
                                            <strong
                                                class="js-grupa-open"
                                                style="color: #333; cursor:pointer; text-decoration: underline;"
                                                data-bs-toggle="modal"
                                                data-bs-target="#grupaStavkeModal"
                                                data-grupa-id="{{ $item->grupa_radova_id }}"
                                                data-grupa-naziv="{{ e($item->grupaRadova->naziv ?? 'N/A') }}"
                                            >{{ $item->grupaRadova->naziv ?? 'N/A' }}</strong>
                                            @endif
                                            @if(!empty($item->gantt_van_dinamike))
                                                <span class="badge bg-success ms-1" title="Ugovoreno, nije na dinamici izvođenja — datumi: {{ ($item->gantt_date_source ?? '') === 'ugovor' ? 'ugovor podizvođača' : 'raspon projekta' }}">
                                                    Ugovoreno · van dinamike
                                                </span>
                                                <div class="small mt-1" style="color: #555;">
                                                    @php
                                                        $katParts = array_filter([
                                                            $item->vrstaRadova->naziv ?? null,
                                                            $item->pozicijaRadova->naziv ?? ($item->pozicijaRadova->opis ?? null),
                                                            $item->opis ?? null,
                                                        ]);
                                                    @endphp
                                                    @if(!empty($katParts))
                                                        {{ implode(' · ', $katParts) }}
                                                    @else
                                                        <span class="text-muted">Kategorije nisu povezane (npr. Ostale usluge)</span>
                                                    @endif
                                                </div>
                                            @endif
                                            @if(!empty($ganttPred) || !empty($ganttSucc))
                                                <div class="small mt-1" style="color: #555; font-size: 11px;">
                                                    @if(!empty($ganttPred))
                                                        <div>Prethodne aktivnosti:
                                                            @foreach($ganttPred as $peer)
                                                                @if(!empty($peer['plan_id']))
                                                                    <a href="#gantt-plan-{{ $peer['plan_id'] }}" class="js-gantt-plan-link">{{ $peer['label'] }}</a>
                                                                @else
                                                                    {{ $peer['label'] }}
                                                                @endif
                                                                @if(! $loop->last) · @endif
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    @if(!empty($ganttSucc))
                                                        <div>Nasledne aktivnosti:
                                                            @foreach($ganttSucc as $peer)
                                                                @if(!empty($peer['plan_id']))
                                                                    <a href="#gantt-plan-{{ $peer['plan_id'] }}" class="js-gantt-plan-link">{{ $peer['label'] }}</a>
                                                                @else
                                                                    {{ $peer['label'] }}
                                                                @endif
                                                                @if(! $loop->last) · @endif
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                            @php
                                                $ls = $item->group_label_source ?? null;
                                                $lsLabel = is_array($ls) ? ($ls['label'] ?? null) : null;
                                                $lsNapomena = is_array($ls) ? ($ls['napomene'] ?? null) : null;
                                                $lsVer = is_array($ls) ? ($ls['verzija_br'] ?? null) : null;
                                                $lsSrcPlanId = is_array($ls) ? ($ls['plan_ugovaranja_id'] ?? null) : null;
                                                $lsSrcPlanNaziv = is_array($ls) ? ($ls['plan_naziv'] ?? null) : null;
                                            @endphp
                                            @if($lsLabel === 'kriticna')
                                                <span
                                                    class="badge bg-danger ms-1 js-odstupanje-open"
                                                    style="font-size: 10px; cursor:pointer;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#odstupanjeModal"
                                                    data-plan-id="{{ $item->id }}"
                                                    data-plan-naziv="{{ e($item->grupaRadova->naziv ?? ($item->pozicijaRadova->naziv ?? '')) }}"
                                                    data-odstupanje-poc="{{ $odstupanjePocetka }}"
                                                    data-odstupanje-kraj="{{ $odstupanjeKraja }}"
                                                    data-src-ver="{{ $lsVer }}"
                                                    data-src-label="kriticna"
                                                    data-src-napomena="{{ e((string)($lsNapomena ?? '')) }}"
                                                    data-src-plan-id="{{ $lsSrcPlanId }}"
                                                    data-src-plan-naziv="{{ e((string)($lsSrcPlanNaziv ?? '')) }}"
                                                >Kritična</span>
                                            @elseif($lsLabel === 'stop')
                                                <span
                                                    class="badge bg-dark ms-1 js-odstupanje-open"
                                                    style="font-size: 10px; cursor:pointer;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#odstupanjeModal"
                                                    data-plan-id="{{ $item->id }}"
                                                    data-plan-naziv="{{ e($item->grupaRadova->naziv ?? ($item->pozicijaRadova->naziv ?? '')) }}"
                                                    data-odstupanje-poc="{{ $odstupanjePocetka }}"
                                                    data-odstupanje-kraj="{{ $odstupanjeKraja }}"
                                                    data-src-ver="{{ $lsVer }}"
                                                    data-src-label="stop"
                                                    data-src-napomena="{{ e((string)($lsNapomena ?? '')) }}"
                                                    data-src-plan-id="{{ $lsSrcPlanId }}"
                                                    data-src-plan-naziv="{{ e((string)($lsSrcPlanNaziv ?? '')) }}"
                                                >STOP</span>
                                            @endif
                                            @if($ganttVisakNotes !== [])
                                                <span
                                                    class="badge bg-danger ms-1 js-odstupanje-open"
                                                    style="font-size: 10px; cursor:pointer;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#odstupanjeModal"
                                                    data-plan-id="{{ $item->id }}"
                                                    data-plan-naziv="{{ e($item->grupaRadova->naziv ?? ($item->pozicijaRadova->naziv ?? '')) }}"
                                                    data-odstupanje-poc="{{ $odstupanjePocetka }}"
                                                    data-odstupanje-kraj="{{ $odstupanjeKraja }}"
                                                    data-src-ver="{{ $srcVer }}"
                                                    data-src-label="visak"
                                                    data-src-napomena="{{ e(implode("\n", $ganttVisakNotes)) }}"
                                                    title="{{ e(implode("\n", $ganttVisakNotes)) }}"
                                                >Višak &gt;20%</span>
                                            @endif
                                            @php $ganttDopunskeDin = collect($item->dinamike ?? [])->filter(fn ($d) => !empty($d->dopunska_ponuda))->values(); @endphp
                                            @foreach($ganttDopunskeDin as $dDin)
                                                <div class="small mt-1 d-flex flex-wrap align-items-center gap-1">
                                                    @include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $dDin, 'compact' => true])
                                                    <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $dDin->verzija_br, 'dinamika_id' => $dDin->id]) }}"
                                                       class="text-nowrap"
                                                       title="Otvori stavku u Dinamici izvođenja (v{{ (int) $dDin->verzija_br }})">
                                                        Dinamika #{{ $dDin->id }}
                                                    </a>
                                                    @if($canSeeMoney && $dDin->odobrenaListaPonuda && $dDin->odobrenaListaPonuda->vrednost_radova !== null)
                                                        <span class="text-muted">· odobrena ponuda:</span>
                                                        <strong>{{ number_format((float) $dDin->odobrenaListaPonuda->vrednost_radova, 2, ',', '.') }}</strong>
                                                        @if($dDin->odobrenaListaPonuda->valuta_placanja)
                                                            <span class="text-muted">{{ $dDin->odobrenaListaPonuda->valuta_placanja }}</span>
                                                        @endif
                                                    @elseif(! $canSeeMoney && $dDin->odobrena_lista_ponuda_id)
                                                        <span class="text-muted small">· odobrena ponuda (vrednost skrivena)</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                            <br>
                                            <small style="color: #555;">
                                                @php
                                                $dinamikaVrednost = collect($item->dinamike ?? [])->sum(function($d){ return $d->planirana_vrednost_radova ?? 0; });
                                                $odobrenaVrednost = optional($item->odobrenaPonuda)->vrednost_radova ?? null;
                                                @endphp
                                                <small>Vrednost radova iz ponude: 
                                                    @if($canSeeMoney) 
                                                    @if($dinamikaVrednost) 
                                                    <div><small>Dinamika: {{ number_format($dinamikaVrednost, 2, ',', '.') }}</small></div> 
                                                    @endif 
                                                    @if($odobrenaVrednost) 
                                                    <div><small>Odobrena ponuda: {{ number_format($odobrenaVrednost, 2, ',', '.') }}</small></div>
                                                    @endif 
                                                    @if(!$item->vrednost_radova && !$dinamikaVrednost && !$odobrenaVrednost) 
                                                    <span class="text-muted">-</span> @endif 
                                                    @else <span class="text-muted">-</span>
                                                    @endif 
                                                </small>
                                                @if($item->pozicijaRadova)
                                                    - {{ $item->pozicijaRadova->naziv }}
                                                @endif
                                            </small>
                                            @if(isset($item->procenat_izvedeno))
                                                <br>
                                                <span class="mt-1 d-inline-block" style="font-size: 11px;" title="{{ ($item->status ?? '') === 'zavrseno' ? 'Status završeno → 100%' : 'Procenat po vremenu: protekli deo planiranog perioda (' . $pocetakDate->format('d.m.Y') . ' – ' . $krajDate->format('d.m.Y') . ') u odnosu na današnji datum.' }}">
                                                    <i class="fas fa-chart-line text-primary"></i>
                                                    <strong>{{ number_format($item->procenat_izvedeno, 1) }}%</strong>
                                                    @if(($item->status ?? '') === 'zavrseno')
                                                        <span class="text-muted">(završeno)</span>
                                                    @else
                                                        <span class="text-muted">(vreme)</span>
                                                    @endif
                                                </span>
                                            @endif
                                        </td>
                                        <td style="position: sticky; left: 0; background: {{ $accordionChild ? '#fafbfc' : 'white' }}; z-index: 4; color: #333;">
                                            @php
                                                $ugovorPodizvodjac = $item->poslednjiUgovorPodizvodjac ?? null;
                                                $ugovorViewUrl = !empty($ugovorPodizvodjac?->google_file_id)
                                                    ? ('https://drive.google.com/file/d/' . $ugovorPodizvodjac->google_file_id . '/view')
                                                    : null;
                                            @endphp
                                            <small style="color: #555;">
                                                @if(($canOpenPartnerModal ?? $canSeeMoney) && trim((string) ($item->kooperant ?? '')) !== '')
                                                    @php
                                                        $koopPartnerNaziv = trim((string) ($ugovorPodizvodjac?->partner?->naziv ?? ''));
                                                        $koopAliases = array_values(array_unique(array_filter([
                                                            trim((string) ($item->kooperant ?? '')),
                                                            $koopPartnerNaziv,
                                                        ])));
                                                    @endphp
                                                    <button type="button"
                                                        class="btn btn-link btn-sm p-0 align-baseline text-decoration-underline js-gantt-ugovor-situacije"
                                                        style="color: #555; font-size: inherit;"
                                                        title="{{ ($canSeeMoney ?? false) ? 'Plaćene fakture / situacije / GK količine' : 'Unesi količine iz građevinske knjige' }}"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#ganttUgovorSituacijeModal"
                                                        data-ugovor-id="{{ $ugovorPodizvodjac->id ?? '' }}"
                                                        data-plan-id="{{ $item->id }}"
                                                        data-partner="{{ e(trim((string) ($item->kooperant ?? ''))) }}"
                                                        data-partner-aliases="{{ e(json_encode($koopAliases, JSON_UNESCAPED_UNICODE)) }}"
                                                        data-kooperant-id="{{ $ugovorPodizvodjac->poslovni_partner_id ?? '' }}"
                                                        data-lista-url="{{ ($ugovorPodizvodjac && $ugovorPodizvodjac->poslovni_partner_id) ? route('lista-faktura-ulazna', $project) . '?kooperant_id=' . $ugovorPodizvodjac->poslovni_partner_id . '&ugovor_ref=u:' . $ugovorPodizvodjac->id : route('lista-faktura-ulazna', $project) }}"
                                                    >{{ $item->kooperant }}</button>
                                                @else
                                                    {{ $item->kooperant ?? '-' }}
                                                @endif
                                                @if($canEditUgovor && $ugovorPodizvodjac)
                                                    <a
                                                        href="{{ route('plan.podugovaranja.index', $project->id) }}#edit-ugovor-{{ $ugovorPodizvodjac->id }}"
                                                        class="ms-1 text-warning fw-semibold text-decoration-none"
                                                        title="Otvori izmenu ugovora"
                                                    >
                                                        Izmeni ugovor
                                                    </a>
                                                @elseif($canSeeMoney && $ugovorViewUrl)
                                                    <a
                                                        href="{{ $ugovorViewUrl }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="ms-1 text-primary fw-semibold text-decoration-none"
                                                        title="Otvori ugovor u novom tabu"
                                                    >
                                                        Otvori ugovor
                                                    </a>
                                                @endif
                                                @php
                                                    $ostaloNaplataPct = ($ugovorPodizvodjac && isset($ganttOstaloNaplataPctByUgovorId[$ugovorPodizvodjac->id]))
                                                        ? (float) $ganttOstaloNaplataPctByUgovorId[$ugovorPodizvodjac->id]
                                                        : null;
                                                @endphp
                                                @if($ostaloNaplataPct !== null && ($canEnterGk ?? $canSeeMoney ?? false))
                                                    <div class="mt-1">
                                                        <span class="badge {{ $ostaloNaplataPct <= 10 ? 'text-bg-danger' : ($ostaloNaplataPct <= 30 ? 'text-bg-warning' : 'text-bg-primary') }}"
                                                              title="Koliko od ugovorene sume podizvođaču još ostaje da naplati. Računa se od izdatih situacija, a ako ih nema od već isplaćenog.">
                                                            Ostalo za naplatu {{ number_format($ostaloNaplataPct, 1, ',', '.') }}%
                                                        </span>
                                                    </div>
                                                @endif
                                            </small>
                                        </td>
                                        <td>
                                            @php
                                                $statusConfig = [
                                                    'nije_ugovoreno' => ['label' => 'Nije ugovoreno', 'color' => 'secondary', 'icon' => 'clock'],
                                                    'u_postupku' => ['label' => 'U postupku', 'color' => 'info', 'icon' => 'hourglass-half'],
                                                    'planirano' => ['label' => 'Planirano', 'color' => 'secondary', 'icon' => 'clock'],
                                                    'u toku ugovaranja' => ['label' => 'U toku ugovaranja', 'color' => 'info', 'icon' => 'hourglass-half'],
                                                    'ugovoreno' => ['label' => 'Ugovoreno', 'color' => 'success', 'icon' => 'check-circle'],
                                                    'u_izvrsenju' => ['label' => 'U izvršenju', 'color' => 'primary', 'icon' => 'cog'],
                                                    'zavrseno' => ['label' => 'Završeno', 'color' => 'success', 'icon' => 'check-double'],
                                                    'stornirano' => ['label' => 'Stornirano', 'color' => 'danger', 'icon' => 'times-circle'],
                                                ];
                                                $ugPod = $item->poslednjiUgovorPodizvodjac ?? null;
                                                $hasUgovorFile = $item->relationLoaded('files')
                                                    ? $item->files->where('type', 'ugovor')->isNotEmpty()
                                                    : false;
                                                $hasUgovorDrive = (bool) ($ugPod && !empty($ugPod->google_file_id));
                                                $effectiveStatus = ($hasUgovorFile || $hasUgovorDrive) ? 'ugovoreno' : ($item->status ?? null);
                                                $status = $statusConfig[$effectiveStatus] ?? ['label' => $effectiveStatus ?? 'N/A', 'color' => 'secondary', 'icon' => 'question'];
                                            @endphp
                                            @if($effectiveStatus === 'ugovoreno')
                                                <span
                                                    class="d-inline-block rounded-circle bg-success"
                                                    style="width: 12px; height: 12px; vertical-align: middle;"
                                                    title="Ugovoreno"
                                                    data-bs-toggle="tooltip"
                                                    aria-label="Ugovoreno"
                                                ></span>
                                            @else
                                                <span class="badge bg-{{ $status['color'] }}" style="font-size: 10px;">
                                                    <i class="fas fa-{{ $status['icon'] }}"></i> {{ $status['label'] }}
                                                </span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($canSeeMoney)
                                                @php
                                                    $ugovorPod = $item->poslednjiUgovorPodizvodjac ?? null;
                                                    $ugovorenaVrednost = $ugovorPod && (float) ($ugovorPod->vrednost ?? 0) > 0
                                                        ? (float) $ugovorPod->vrednost
                                                        : null;
                                                    $valutaPu = strtoupper(trim((string) ($ugovorPod?->valuta ?? $item->valuta ?? 'RSD'))) ?: 'RSD';
                                                    if ($ugovorenaVrednost === null && $item->vrednost_radova && (float) $item->vrednost_radova > 0) {
                                                        $ugovorenaVrednost = (float) $item->vrednost_radova;
                                                        $valutaPu = strtoupper(trim((string) ($item->valuta ?? $valutaPu))) ?: 'RSD';
                                                    }
                                                    $saldoGantt = ($ugovorPod && !empty($ganttSaldoByUgovorId[$ugovorPod->id]))
                                                        ? $ganttSaldoByUgovorId[$ugovorPod->id]
                                                        : null;
                                                    $sitGantt = ($ugovorPod && !empty($ganttSituacijeByUgovorId[$ugovorPod->id]))
                                                        ? $ganttSituacijeByUgovorId[$ugovorPod->id]
                                                        : null;

                                                    $partnerNazivGantt = trim((string) ($item->kooperant ?? ''));
                                                    $partnerAliasNaziv = trim((string) ($ugovorPod?->partner?->naziv ?? ''));
                                                    $partnerAliasesGantt = array_values(array_unique(array_filter([$partnerNazivGantt, $partnerAliasNaziv])));
                                                    $normPartner = static function (string $s): string {
                                                        return str_replace('.', '', mb_strtolower(trim($s)));
                                                    };
                                                    $aliasNorms = array_map($normPartner, $partnerAliasesGantt);
                                                    $psitRowsKoop = collect($ganttIsplDetailRows ?? [])->filter(function ($r) use ($aliasNorms, $normPartner) {
                                                        $p = $normPartner((string) ($r['partner'] ?? ''));
                                                        if ($p === '' || $aliasNorms === []) {
                                                            return false;
                                                        }
                                                        foreach ($aliasNorms as $a) {
                                                            if ($a === '') {
                                                                continue;
                                                            }
                                                            if ($p === $a || str_contains($p, $a) || str_contains($a, $p)) {
                                                                return true;
                                                            }
                                                        }
                                                        return false;
                                                    });
                                                    $psitBroj = $psitRowsKoop->count();
                                                    $psitSumaRsd = round((float) $psitRowsKoop->sum('iznos_rsd'), 2);
                                                    $eurRateDefault = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 117.5);
                                                    if ($eurRateDefault <= 0) {
                                                        $eurRateDefault = 117.5;
                                                    }
                                                    $isEurPu = in_array($valutaPu, ['EUR', '€', 'EVRO', 'EURO'], true);
                                                    $isRsdPu = in_array($valutaPu, ['RSD', 'DIN', 'РСД', ''], true) || $valutaPu === '—';
                                                    // Isplaćeno: PSIT (RSD) → valuta ugovora; fallback situacije portal
                                                    $isplacenoUValuti = 0.0;
                                                    $isplacenoIzvor = null;
                                                    if ($psitSumaRsd > 0) {
                                                        $isplacenoUValuti = $isEurPu
                                                            ? round($psitSumaRsd / $eurRateDefault, 2)
                                                            : ($isRsdPu ? $psitSumaRsd : round($psitSumaRsd / $eurRateDefault, 2));
                                                        $isplacenoIzvor = 'psit';
                                                    } elseif ($sitGantt && (float) ($sitGantt['suma_placeno'] ?? 0) > 0) {
                                                        $isplacenoUValuti = (float) $sitGantt['suma_placeno'];
                                                        $isplacenoIzvor = 'situacije';
                                                    }
                                                    $ugovorIznos = (float) ($ugovorenaVrednost ?? ($saldoGantt['vrednost_ugovora'] ?? 0));
                                                    $preostaloUValuti = $ugovorIznos > 0
                                                        ? round(max(0, $ugovorIznos - $isplacenoUValuti), 2)
                                                        : null;
                                                    $iskoriscenoPct = $ugovorIznos > 0
                                                        ? round($isplacenoUValuti / $ugovorIznos * 100, 1)
                                                        : 0.0;
                                                    $limitPct = (float) ($saldoGantt['limit_privremene_procenat'] ?? 90);
                                                    $unutarLimita = $iskoriscenoPct <= $limitPct + 0.05;
                                                @endphp
                                                @if($ugovorenaVrednost)
                                                    <strong class="js-gantt-amt" style="color: #333;"
                                                            data-amount="{{ $ugovorenaVrednost }}"
                                                            data-currency="{{ $valutaPu }}">
                                                        <span class="js-gantt-amt-val">{{ number_format($ugovorenaVrednost, 2, ',', '.') }}</span>
                                                        <span class="text-muted js-gantt-amt-cur">{{ $valutaPu }}</span>
                                                    </strong>
                                                @else
                                                    <span class="text-muted">nije unesena ugovorna vrednost</span>
                                                @endif
                                                @if($ugovorIznos > 0)
                                                    <div class="small mt-1 js-gantt-pu-saldo"
                                                         data-ugovor-amount="{{ $ugovorIznos }}"
                                                         data-ugovor-currency="{{ $valutaPu }}"
                                                         data-psit-rsd="{{ $psitSumaRsd }}"
                                                         data-situacije-paid="{{ (float) ($sitGantt['suma_placeno'] ?? 0) }}"
                                                         data-situacije-currency="{{ strtoupper(trim((string) ($sitGantt['valuta'] ?? $valutaPu))) }}"
                                                         data-prefer-psit="{{ $psitSumaRsd > 0 ? '1' : '0' }}"
                                                         data-limit-pct="{{ $limitPct }}"
                                                         title="Preostalo = vrednost ugovora podizvođača − već isplaćeno (PSIT / situacije)">
                                                        @if($isplacenoUValuti > 0)
                                                            <span class="text-success fw-semibold">Isplaćeno:
                                                                <span class="js-gantt-amt js-gantt-isplaceno-amt"
                                                                      data-amount="{{ $isplacenoUValuti }}"
                                                                      data-currency="{{ $valutaPu }}">
                                                                    <span class="js-gantt-amt-val">{{ number_format($isplacenoUValuti, 2, ',', '.') }}</span>
                                                                    <span class="js-gantt-amt-cur">{{ $valutaPu }}</span>
                                                                </span>
                                                            </span>
                                                            <br>
                                                        @endif
                                                        <span class="text-primary fw-semibold">Preostalo:
                                                            <span class="js-gantt-amt js-gantt-preostalo-amt"
                                                                  data-amount="{{ $preostaloUValuti }}"
                                                                  data-currency="{{ $valutaPu }}">
                                                                <span class="js-gantt-amt-val">{{ number_format((float) $preostaloUValuti, 2, ',', '.') }}</span>
                                                                <span class="js-gantt-amt-cur">{{ $valutaPu }}</span>
                                                            </span>
                                                        </span>
                                                        <br>
                                                        <span class="js-gantt-iskorisceno {{ $unutarLimita ? 'text-success' : 'text-danger' }}">
                                                            Iskorišćeno <span class="js-gantt-iskorisceno-pct">{{ number_format($iskoriscenoPct, 1, ',', '.') }}</span>%
                                                            / max {{ number_format($limitPct, 0, ',', '.') }}%
                                                        </span>
                                                        @if($psitBroj > 0)
                                                            <br>
                                                            <span class="text-success" title="Detalj: klik na ime kooperanta">
                                                                PSIT isplata: {{ $psitBroj }}
                                                                · <span class="js-gantt-amt"
                                                                        data-amount="{{ $psitSumaRsd }}"
                                                                        data-currency="RSD">
                                                                    <span class="js-gantt-amt-val">{{ number_format($psitSumaRsd, 2, ',', '.') }}</span>
                                                                    <span class="js-gantt-amt-cur">RSD</span>
                                                                </span>
                                                            </span>
                                                        @endif
                                                        @if($sitGantt && (int) ($sitGantt['broj'] ?? 0) > 0)
                                                            <br>
                                                            <span class="text-muted">
                                                                Situacije (portal): {{ (int) $sitGantt['broj'] }}
                                                                ({{ (int) $sitGantt['broj_placenih'] }} plaćen{{ (int) $sitGantt['broj_placenih'] === 1 ? 'a' : 'e' }})
                                                                · isplaćeno
                                                                <span class="js-gantt-amt"
                                                                      data-amount="{{ (float) ($sitGantt['suma_placeno'] ?? 0) }}"
                                                                      data-currency="{{ strtoupper(trim((string) ($sitGantt['valuta'] ?? 'RSD'))) }}">
                                                                    <span class="js-gantt-amt-val">{{ $sitGantt['suma_placeno_fmt'] }}</span>
                                                                    <span class="js-gantt-amt-cur">{{ $sitGantt['valuta'] }}</span>
                                                                </span>
                                                            </span>
                                                        @endif
                                                    </div>
                                                @elseif($ugovorPod && ($psitBroj > 0 || ($sitGantt && (int) ($sitGantt['broj'] ?? 0) > 0)))
                                                    <div class="small mt-1">
                                                        @if($psitBroj > 0)
                                                            <span class="text-success" title="Detalj: klik na ime kooperanta">
                                                                PSIT isplata: {{ $psitBroj }}
                                                                · <span class="js-gantt-amt"
                                                                        data-amount="{{ $psitSumaRsd }}"
                                                                        data-currency="RSD">
                                                                    <span class="js-gantt-amt-val">{{ number_format($psitSumaRsd, 2, ',', '.') }}</span>
                                                                    <span class="js-gantt-amt-cur">RSD</span>
                                                                </span>
                                                            </span>
                                                            <br>
                                                        @endif
                                                        @if($sitGantt && (int) ($sitGantt['broj'] ?? 0) > 0)
                                                            <span class="text-muted">
                                                                Situacije (portal): {{ (int) $sitGantt['broj'] }}
                                                                ({{ (int) $sitGantt['broj_placenih'] }} plaćen{{ (int) $sitGantt['broj_placenih'] === 1 ? 'a' : 'e' }})
                                                                · isplaćeno
                                                                <span class="js-gantt-amt"
                                                                      data-amount="{{ (float) ($sitGantt['suma_placeno'] ?? 0) }}"
                                                                      data-currency="{{ strtoupper(trim((string) ($sitGantt['valuta'] ?? 'RSD'))) }}">
                                                                    <span class="js-gantt-amt-val">{{ $sitGantt['suma_placeno_fmt'] }}</span>
                                                                    <span class="js-gantt-amt-cur">{{ $sitGantt['valuta'] }}</span>
                                                                </span>
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            @php
                                                $prikazPlanPocetak = $hasPlanirano && $planiraniPocetak ? $planiraniPocetak : $pocetakDate;
                                                $prikazPlanKraj = $hasPlanirano && $planiraniKraj ? $planiraniKraj : $krajDate;
                                            @endphp
                                            <div title="Planirani početak" style="color: {{ ($hasRealno && $realniPocetak) ? '#6c757d' : '#0d6efd' }};">
                                                {{ $prikazPlanPocetak->format('d.m.Y') }}
                                            </div>
                                            @if($hasRealno && $realniPocetak)
                                                <div style="font-size: 10px; color: #006400; font-weight: 600;" title="Realni početak (dinamika)">
                                                    {{ $realniPocetak->format('d.m.Y') }}
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <div title="Planirani kraj" style="color: {{ ($hasRealno && $realniKraj) ? '#6c757d' : '#0d6efd' }};">
                                                {{ $prikazPlanKraj->format('d.m.Y') }}
                                            </div>
                                            @if($hasRealno && $realniKraj)
                                                <div style="font-size: 10px; color: #006400; font-weight: 600;" title="Realni kraj (dinamika)">
                                                    {{ $realniKraj->format('d.m.Y') }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span>{{ $trajanje }}d</span>
                                            @if($hasPomeranjePlan && $pomeranjeDeltaStart !== null && $pomeranjeDeltaStart != 0)
                                                <br>
                                                <small
                                                    class="badge bg-warning text-dark js-odstupanje-open"
                                                    style="cursor: pointer;"
                                                    title="Pomeranje planiranog početka"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#odstupanjeModal"
                                                    data-plan-id="{{ $item->id }}"
                                                    data-plan-naziv="{{ e($item->pozicijaRadova->naziv ?? ($item->grupaRadova->naziv ?? '')) }}"
                                                    data-odstupanje-poc="{{ $pomeranjeDeltaStart }}"
                                                    data-odstupanje-kraj="{{ $pomeranjeFromKraj && $pomeranjeToKraj ? $pomeranjeFromKraj->diffInDays($pomeranjeToKraj, false) : '' }}"
                                                    data-src-ver="{{ $pomeranjePlan['verzija_br'] ?? '' }}"
                                                    data-src-label="pomereno"
                                                    data-src-napomena="{{ e((string)($pomeranjePlan['napomene'] ?? '')) }}"
                                                >
                                                    Pomereno {{ $pomeranjeDeltaStart > 0 ? '+' : '' }}{{ $pomeranjeDeltaStart }}d
                                                </small>
                                            @endif
                                            @if($odstupanjeKraja !== null)
                                                <br>
                                                <small
                                                    class="badge bg-{{ $odstupanjeKraja > 0 ? 'danger' : ($odstupanjeKraja < 0 ? 'success' : 'secondary') }} js-odstupanje-open"
                                                    style="cursor: pointer;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#odstupanjeModal"
                                                    data-plan-id="{{ $item->id }}"
                                                    data-plan-naziv="{{ e($item->pozicijaRadova->naziv ?? ($item->grupaRadova->naziv ?? '')) }}"
                                                    data-odstupanje-poc="{{ $odstupanjePocetka }}"
                                                    data-odstupanje-kraj="{{ $odstupanjeKraja }}"
                                                    data-src-ver="{{ $srcVer }}"
                                                    data-src-label="{{ e((string)($srcLabel ?? '')) }}"
                                                    data-src-napomena="{{ e((string)($srcNapomena ?? '')) }}"
                                                >
                                                    {{ $odstupanjeKraja > 0 ? '+' : '' }}{{ $odstupanjeKraja }}d
                                                </small>
                                            @endif
                                            @if($srcLabel === 'stop')
                                                <br>
                                                <small
                                                    class="badge bg-dark js-odstupanje-open"
                                                    style="cursor:pointer;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#odstupanjeModal"
                                                    data-plan-id="{{ $item->id }}"
                                                    data-plan-naziv="{{ e($item->pozicijaRadova->naziv ?? ($item->grupaRadova->naziv ?? '')) }}"
                                                    data-odstupanje-poc="{{ $odstupanjePocetka }}"
                                                    data-odstupanje-kraj="{{ $odstupanjeKraja }}"
                                                    data-src-ver="{{ $srcVer }}"
                                                    data-src-label="stop"
                                                    data-src-napomena="{{ e((string)($srcNapomena ?? '')) }}"
                                                >STOP</small>
                                            @endif
                                        </td>
                                        <td class="text-center small">
                                            @if(isset($item->procenat_izvedeno))
                                                <span class="badge bg-{{ $item->procenat_izvedeno >= 100 ? 'success' : ($item->procenat_izvedeno > 0 ? 'primary' : 'secondary') }}">
                                                    {{ number_format($item->procenat_izvedeno, 0) }}%
                                                </span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @php
                                                $qtyK = $item->gantt_kolicina_kontrola ?? null;
                                                $hasPozicije = is_array($qtyK) && (int) ($qtyK['pozicija_ukupno'] ?? 0) > 0;
                                                $hasQtyK = is_array($qtyK) && ($hasPozicije || (float) ($qtyK['plan_qty'] ?? 0) > 0);
                                                $qtyPad = $hasQtyK ? 14 : 0;
                                                $qtyFillPct = $hasQtyK
                                                    ? min(100, max(0, (float) ($qtyK['pct'] ?? 0)))
                                                    : 0;
                                                $qtyJed = $hasQtyK ? trim((string) ($qtyK['jedinica'] ?? '')) : '';
                                                $qtyLabel = '';
                                                if ($hasPozicije) {
                                                    $qtyLabel = ($qtyK['pozicija_label'] ?? (($qtyK['pozicija_zatvoreno'] ?? 0).' / '.$qtyK['pozicija_ukupno'])).' poz.';
                                                    if ((int) ($qtyK['visak_count'] ?? 0) > 0) {
                                                        $qtyLabel .= ' višak';
                                                    }
                                                } elseif ($hasQtyK) {
                                                    $qtyLabel = (
                                                        ((float) ($qtyK['gk_qty'] ?? 0) > 0)
                                                            ? ($qtyK['gk_qty_fmt'] . ' / ' . $qtyK['plan_qty_fmt'])
                                                            : $qtyK['plan_qty_fmt']
                                                    ) . ($qtyJed !== '' ? (' ' . $qtyJed) : '');
                                                }
                                                $odobrenaParts = $hasQtyK ? array_values(array_filter([
                                                    $qtyK['odobrena_partner'] ?? null,
                                                    (($canSeeMoney ?? false) && ! empty($qtyK['odobrena_vrednost_fmt']))
                                                        ? $qtyK['odobrena_vrednost_fmt']
                                                        : null,
                                                    $qtyK['odobrena_fajl'] ?? null,
                                                ])) : [];
                                                $visakNapomene = $hasQtyK ? array_values(array_filter($qtyK['visak_napomene'] ?? [])) : [];
                                                $qtyTitle = $hasQtyK
                                                    ? (
                                                        ($hasPozicije
                                                            ? ('Pozicije predmera: zatvoreno '.$qtyK['pozicija_zatvoreno'].' / ukupno '.$qtyK['pozicija_ukupno'])
                                                            : ('Količine: ugovorena ponuda vs realizacija')
                                                        )
                                                        . (match ($qtyK['izvor'] ?? '') {
                                                            'odobrena_ponuda' => ' (odobrene pozicije)',
                                                            'predmer' => ' (kontrola iz predmera, uvoz ponude još nije urađen)',
                                                            'dinamika' => ' (kontrola iz dinamike, uvoz ponude još nije urađen)',
                                                            'plan' => ' (kontrola iz plana, uvoz ponude još nije urađen)',
                                                            default => '',
                                                        })
                                                        . (! $hasPozicije
                                                            ? (': ugovoreno ' . $qtyK['plan_qty_fmt']
                                                                . ($qtyJed !== '' ? (' ' . $qtyJed) : '')
                                                                . ((float) ($qtyK['gk_qty'] ?? 0) > 0
                                                                    ? ('; realizacija (ručni unos) ' . $qtyK['gk_qty_fmt'] . ' (' . number_format((float) $qtyK['pct'], 1, ',', '.') . '%)')
                                                                    : '; realizacija još nije uneta'))
                                                            : '')
                                                        . (!empty($qtyK['opis']) ? (' — ' . $qtyK['opis']) : '')
                                                        . ($odobrenaParts !== [] ? (' — Odobrena ponuda: ' . implode(' · ', $odobrenaParts)) : '')
                                                        . ($visakNapomene !== [] ? (' — ' . implode(' ', $visakNapomene)) : '')
                                                    )
                                                    : '';
                                                $pozicijeOtvorene = $hasPozicije
                                                    && (int) ($qtyK['pozicija_zatvoreno'] ?? 0) < (int) ($qtyK['pozicija_ukupno'] ?? 0);
                                                $qtyBarColor = $pozicijeOtvorene
                                                    ? '#dc3545'
                                                    : (!empty($visakNapomene) ? '#dc3545' : (!empty($qtyK['visak_count']) ? '#fd7e14' : '#198754'));
                                                $qtyTrack = $pozicijeOtvorene ? '#f8d7da' : '#e8f5e9';
                                                $qtyTextColor = ($pozicijeOtvorene || !empty($visakNapomene))
                                                    ? '#fff'
                                                    : (!empty($qtyK['visak_count']) ? '#7a3b00' : '#0f5132');
                                            @endphp
                                            <div style="position: relative; height: {{ (($hasPlanirano || $hasRealno || $showPomeranjeLane) ? 78 : 48) + $qtyPad + ($showPomeranjeLane ? 22 : 0) }}px; background: #f8f9fa; border-radius: 3px;">
                                                @if($hasQtyK)
                                                    <div style="position: absolute; left: {{ $leftPercent }}%; width: {{ max(0.5, $widthPercent) }}%; height: 11px; background: {{ $qtyTrack }}; border: 1px solid {{ $qtyBarColor }}; border-radius: 3px; top: 1px; overflow: hidden; z-index: 4;"
                                                         title="{{ e($qtyTitle) }}"
                                                         data-bs-toggle="tooltip">
                                                        <div style="width: {{ $qtyFillPct }}%; height: 100%; background: linear-gradient(90deg, {{ $qtyBarColor }}, {{ $qtyBarColor }}); border-radius: 2px;"></div>
                                                        <small style="position: absolute; left: 4px; top: 0; color: {{ $qtyTextColor }}; font-weight: 700; font-size: 8px; line-height: 11px; white-space: nowrap;">
                                                            {{ $qtyLabel }}
                                                        </small>
                                                    </div>
                                                @endif

                                                <!-- Napredak po vremenu (planirani period stavke plana vs danas); status završeno = 100% -->
                                                @if(isset($item->procenat_izvedeno))
                                                    @php
                                                        $vremeOtvoreno = ! empty($pozicijeOtvorene);
                                                        $vremeBoja = $vremeOtvoreno ? '#dc3545' : '#198754';
                                                        $vremeBojaKraj = $vremeOtvoreno ? '#f1aeb5' : '#20c997';
                                                        $vremeTitle = ($item->status ?? '') === 'zavrseno'
                                                            ? 'Završeno: 100%'
                                                            : ('Napredak po vremenu u odnosu na plan ' . $pocetakDate->format('d.m.Y') . ' – ' . $krajDate->format('d.m.Y') . ' (današnji dan: ' . now()->format('d.m.Y') . ')');
                                                        if ($vremeOtvoreno) {
                                                            $vremeTitle .= ' — crveno: pozicije predmera nisu zatvorene količinama ('
                                                                . (int) ($qtyK['pozicija_zatvoreno'] ?? 0) . ' / ' . (int) ($qtyK['pozicija_ukupno'] ?? 0) . ')';
                                                        }
                                                    @endphp
                                                    <div style="position: absolute; left: {{ $leftPercent }}%; width: {{ max(0.5, $widthPercent) }}%; height: 10px; background: #dee2e6; border-radius: 3px; top: {{ 2 + $qtyPad }}px; overflow: hidden; border: 1px solid {{ $vremeOtvoreno ? '#dc3545' : '#adb5bd' }}; z-index: 3;"
                                                         title="{{ $vremeTitle }}"
                                                         data-bs-toggle="tooltip">
                                                        <div style="width: {{ min(100, max(0, $item->procenat_izvedeno)) }}%; height: 100%; background: linear-gradient(90deg, {{ $vremeBoja }}, {{ $vremeBojaKraj }}); border-radius: 2px;"></div>
                                                    </div>
                                                @endif

                                                <!-- Prethodna pozicija (pomeranje) - svetlo siva ghost traka -->
                                                @if($hasPomeranjePlan)
                                                    <div style="position: absolute; left: {{ $pomeranjeFromLeft }}%; width: {{ max(0.5, $pomeranjeFromWidth) }}%; height: 18px; background: rgba(108, 117, 125, 0.18); border: 1px dashed #6c757d; border-radius: 3px; top: {{ 14 + $qtyPad }}px; z-index: 2;"
                                                         title="PRE (pre pomeranja): {{ $pomeranjeFromPocetak->format('d.m.Y') }} - {{ $pomeranjeFromKraj->format('d.m.Y') }}"
                                                         data-bs-toggle="tooltip">
                                                        <small style="position: absolute; left: 3px; top: 1px; color: #495057; font-weight: 600; font-size: 8px;">
                                                            PRE
                                                        </small>
                                                    </div>
                                                    <div style="position: absolute; left: {{ $pomeranjeToLeft }}%; width: {{ max(0.5, $pomeranjeToWidth) }}%; height: 18px; background: rgba(255, 193, 7, 0.35); border: 1px solid #ff9800; border-radius: 3px; top: {{ 14 + $qtyPad }}px; z-index: 3;"
                                                         title="NOVO (posle pomeranja): {{ $pomeranjeToPocetak->format('d.m.Y') }} - {{ $pomeranjeToKraj->format('d.m.Y') }}{{ $pomeranjeDeltaStart !== null ? ' · Δ start ' . ($pomeranjeDeltaStart > 0 ? '+' : '') . $pomeranjeDeltaStart . 'd' : '' }}"
                                                         data-bs-toggle="tooltip">
                                                        <small style="position: absolute; left: 3px; top: 1px; color: #e65100; font-weight: 700; font-size: 8px;">
                                                            POMERENO
                                                        </small>
                                                    </div>
                                                    @php
                                                        $pomMinLeft = min($pomeranjeFromLeft, $pomeranjeToLeft);
                                                        $pomMaxRight = max($pomeranjeFromLeft + $pomeranjeFromWidth, $pomeranjeToLeft + $pomeranjeToWidth);
                                                        $pomSpan = max(0.5, $pomMaxRight - $pomMinLeft);
                                                    @endphp
                                                    <div class="js-odstupanje-open"
                                                         style="position: absolute; left: {{ $pomMinLeft }}%; width: {{ $pomSpan }}%; height: 2px; background: #ff9800; top: {{ 33 + $qtyPad }}px; cursor:pointer; z-index: 2;"
                                                         title="Pomeranje plana: {{ $pomeranjeFromPocetak->format('d.m.Y') }} → {{ $pomeranjeToPocetak->format('d.m.Y') }}"
                                                         data-bs-toggle="modal"
                                                         data-bs-target="#odstupanjeModal"
                                                         data-plan-id="{{ $item->id }}"
                                                         data-plan-naziv="{{ e($item->pozicijaRadova->naziv ?? ($item->grupaRadova->naziv ?? '')) }}"
                                                         data-odstupanje-poc="{{ $pomeranjeDeltaStart }}"
                                                         data-odstupanje-kraj="{{ $pomeranjeFromKraj && $pomeranjeToKraj ? $pomeranjeFromKraj->diffInDays($pomeranjeToKraj, false) : '' }}"
                                                         data-src-ver="{{ $pomeranjePlan['verzija_br'] ?? '' }}"
                                                         data-src-label="pomereno"
                                                         data-src-napomena="{{ e((string)($pomeranjePlan['napomene'] ?? '')) }}"
                                                    ></div>
                                                @endif

                                                @if($hasPomeranjeRealno)
                                                    <div style="position: absolute; left: {{ $pomeranjeRealFromLeft }}%; width: {{ max(0.5, $pomeranjeRealFromWidth) }}%; height: 14px; background: rgba(108, 117, 125, 0.15); border: 1px dashed #6c757d; border-radius: 3px; top: {{ ($hasPomeranjePlan ? 38 : 14) + $qtyPad }}px; z-index: 2;"
                                                         title="PRE realno (pre pomeranja)"
                                                         data-bs-toggle="tooltip">
                                                        <small style="position: absolute; left: 3px; top: 0; color: #495057; font-size: 8px;">PRE R</small>
                                                    </div>
                                                @endif

                                                <!-- Planirana verzija (iz importa) - svetlo plava, isprekidana -->
                                                @if($hasPlanirano)
                                                    <div style="position: absolute; left: {{ $planiraniLeftPercent }}%; width: {{ $planiraniWidthPercent }}%; height: 22px; background: linear-gradient(135deg, #e3f2fd 25%, transparent 25%, transparent 50%, #e3f2fd 50%, #e3f2fd 75%, transparent 75%, transparent); background-size: 10px 10px; border: 2px dashed #2196F3; border-radius: 4px; top: {{ 16 + $qtyPad + ($showPomeranjeLane ? 22 : 0) }}px; opacity: 0.8;"
                                                         title="PLANIRANO (Import): {{ $planiraniPocetak->format('d.m.Y') }} - {{ $planiraniKraj->format('d.m.Y') }} | Fajl: {{ $item->planirana_verzija['import_file_name'] ?? 'N/A' }}"
                                                         data-bs-toggle="tooltip">
                                                        <small style="position: absolute; left: 3px; top: 2px; color: #1976D2; font-weight: bold; font-size: 9px;">
                                                            📋 PLAN
                                                        </small>
                                                    </div>
                                                @endif
                                                
                                                <!-- Realna verzija - puna boja -->
                                                @if($hasRealno)
                                                    <div style="position: absolute; left: {{ $realniLeftPercent }}%; width: {{ $realniWidthPercent }}%; height: 28px; background: {{ $color }}; border-radius: 4px; border: 2px solid {{ $color }}; top: {{ 44 + $qtyPad + ($showPomeranjeLane ? 22 : 0) }}px; box-shadow: 0 2px 4px rgba(0,0,0,0.2);"
                                                         title="REALNO: {{ $realniPocetak->format('d.m.Y') }} - {{ $realniKraj->format('d.m.Y') }}"
                                                         data-bs-toggle="tooltip">
                                                        <small style="position: absolute; left: 5px; top: 5px; color: white; font-weight: bold; font-size: 10px;">
                                                            ✅ REALNO
                                                        </small>
                                                    </div>
                                                @endif
                                                
                                                <!-- Trenutni plan ugovaranja (ako nema realnih podataka) -->
                                                @if(!$hasRealno && !$hasPlanirano && !$hasPomeranjePlan)
                                                    <div style="position: absolute; left: {{ $leftPercent }}%; width: {{ $widthPercent }}%; height: 30px; background: {{ $color }}; border-radius: 3px; border: 2px solid {{ $color }}; top: {{ 16 + $qtyPad }}px;"
                                                         title="Plan ugovaranja: {{ $pocetakDate->format('d.m.Y') }} - {{ $krajDate->format('d.m.Y') }} ({{ $trajanje }} dana)@if(!empty($ganttPredLabels)) | Prethodne aktivnosti: {{ implode(', ', $ganttPredLabels) }}@endif @if(!empty($ganttSuccLabels)) | Nasledne aktivnosti: {{ implode(', ', $ganttSuccLabels) }}@endif"
                                                         data-bs-toggle="tooltip">
                                                        <small style="position: absolute; left: 5px; top: 5px; color: white; font-weight: bold; font-size: 10px;">
                                                            Plan
                                                        </small>
                                                    </div>
                                                @endif
                                                
                                                <!-- Linija odstupanja -->
                                                @if($hasPlanirano && $hasRealno && ($odstupanjePocetka != 0 || $odstupanjeKraja != 0))
                                                    @php
                                                        $minLeft = min($planiraniLeftPercent, $realniLeftPercent);
                                                        $maxRight = max($planiraniLeftPercent + $planiraniWidthPercent, $realniLeftPercent + $realniWidthPercent);
                                                        $odstupanjeWidth = $maxRight - $minLeft;
                                                    @endphp
                                                    <div class="js-odstupanje-open"
                                                         style="position: absolute; left: {{ $minLeft }}%; width: {{ $odstupanjeWidth }}%; height: 2px; background: #dc3545; top: {{ 31 + $qtyPad + ($showPomeranjeLane ? 22 : 0) }}px; cursor:pointer;" 
                                                         title="Odstupanje: Početak {{ $odstupanjePocetka > 0 ? '+' : '' }}{{ $odstupanjePocetka }}d, Kraj {{ $odstupanjeKraja > 0 ? '+' : '' }}{{ $odstupanjeKraja }}d"
                                                         data-bs-toggle="modal"
                                                         data-bs-target="#odstupanjeModal"
                                                         data-plan-id="{{ $item->id }}"
                                                         data-plan-naziv="{{ e($item->pozicijaRadova->naziv ?? ($item->grupaRadova->naziv ?? '')) }}"
                                                         data-odstupanje-poc="{{ $odstupanjePocetka }}"
                                                         data-odstupanje-kraj="{{ $odstupanjeKraja }}"
                                                         data-src-ver="{{ $srcVer }}"
                                                         data-src-label="{{ e((string)($srcLabel ?? '')) }}"
                                                         data-src-napomena="{{ e((string)($srcNapomena ?? '')) }}"
                                                    >
                                                    </div>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
