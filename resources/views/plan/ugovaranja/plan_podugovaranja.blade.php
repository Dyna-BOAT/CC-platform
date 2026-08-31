@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $canManualValue = auth()->check() && auth()->user()->hasAnyRole([
        'admin',
        'superadmin',
        'Koordinator projekta',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
    ]);
    $currency = $currency ?? null;

    $u = auth()->user();
    $isRukovodilacAG = $u && $u->hasAnyRole([
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
    ]);
    $hasFullAccess = $u && $u->hasAnyRole([
        'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
        'Koordinator projekta', 'Plan i analiza',
        'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije',
        'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP',
        'Pravnik',
    ]);
    $exportOnlyView = $isRukovodilacAG && !$hasFullAccess;
@endphp

@if($exportOnlyView)
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="mb-0">Plan podugovaranja — {{ $project->name }}</h4>
        <a href="{{ route('projects.show', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na projekat</a>
    </div>
    <div class="card">
        <div class="card-body text-center py-5">
            <h5 class="mb-3">Plan podugovaranja</h5>
            <p class="text-muted mb-4">Preuzmite Excel sa listom <strong>ugovorenih podizvođača / kooperanata</strong> (stavke sa ugovorom ili statusom „Ugovoreno”).</p>
            <a href="{{ route('plan.podugovaranja.export', $project->id) }}" class="btn btn-success btn-lg">
                📥 Lista ugovorenih kooperanata (Excel)
            </a>
        </div>
    </div>
</div>
@else
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Plan podugovaranja po fazama</h4>
            <div class="text-muted small">
                Projekat: <strong>{{ $project->name }}</strong> · Ukupno stavki dinamike: <strong>{{ $ukupnoStavki }}</strong>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('plan.podugovaranja.index', $project->id) }}" class="btn btn-outline-secondary btn-sm">
                Ažuriranje ugovaranja
            </a>
            <a href="{{ route('dinamika.manage', ['project' => $project->id]) }}" class="btn btn-outline-primary btn-sm">
                Dinamika izvođenja
            </a>
            @php
                $canRelinkDinamikaPlan = auth()->user() && auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Koordinator projekta',
                    'Plan i analiza', 'Plan i anlaiza',
                    'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije',
                ]);
            @endphp
            @if(($latestDinamikaVerzija ?? 0) > 1 && $canRelinkDinamikaPlan)
            <form method="POST"
                action="{{ route('dinamika.relink-plan', $project->id) }}"
                class="d-inline"
                onsubmit="return confirm('Prepoznati stavke poslednje verzije dinamike u prethodnoj i preneti veze sa planom? Ista kategorija radova (šifra 1.1.0. ili naziv npr. Geodetski radovi) je dovoljna, i kad stavka ima WBS i kad u kategoriji ima više stavki na istom planu.');">
                @csrf
                <button type="submit" class="btn btn-outline-warning btn-sm" title="Posle importa nove verzije dinamike, veze sa plana ostaju na staroj verziji dok se ne prenesu.">
                    Poveži dinamiku v{{ $latestDinamikaVerzija }} sa planom
                </button>
            </form>
            @endif
            <a href="{{ route('plan.podugovaranja.export', $project->id) }}" class="btn btn-success btn-sm">
                📥 Lista ugovorenih kooperanata
            </a>
        </div>
    </div>

    <div class="alert alert-info py-2">
        <strong>Pravilo faza:</strong> faza se čita iz polja <code>napomene</code> na stavci dinamike (prvi token pre zareza).
        Ako napomena nema fazu, stavka ide u grupu <strong>Bez definisane faze</strong>.
    </div>

    <div class="card mb-3">
        <div class="card-body py-2">
            <label for="opisFilter" class="form-label mb-1"><strong>Filter po tekstualnom opisu</strong></label>
            <input
                type="text"
                id="opisFilter"
                class="form-control"
                placeholder="Unesite deo opisa radova..."
            >
            <small class="text-muted">Pretraga radi po koloni „Opis radova“ u svim fazama.</small>
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" id="togglePrikaziDodeljene" {{ !empty($prikaziDodeljene) ? 'checked' : '' }}>
                <label class="form-check-label badge bg-danger" for="togglePrikaziDodeljene">
                    Prikaži i već dodeljene stavke (one koje već imaju stavku plana)
                </label>
            </div>
        </div>
    </div>

    <div class="card mb-3 border-primary border-opacity-25">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-lg-7">
                    <label for="planSelect" class="form-label mb-1"><strong>Dodavanje na plan podugovaranja</strong></label>
                    <select id="planSelect" class="form-select form-select-sm">
                        <option value="">— Izaberite stavku plana ugovaranja —</option>
                        @foreach($planStavke as $plan)
                            @php
                                $kat = implode(' / ', array_filter([
                                    $plan->grupaRadova ? trim(($plan->grupaRadova->sifra ?? '') . ' ' . ($plan->grupaRadova->naziv ?? '')) : null,
                                    $plan->vrstaRadova ? trim(($plan->vrstaRadova->sifra ?? '') . ' ' . ($plan->vrstaRadova->naziv ?? '')) : null,
                                    $plan->pozicijaRadova ? trim(($plan->pozicijaRadova->sifra ?? '') . ' ' . ($plan->pozicijaRadova->naziv ?? '')) : null,
                                    $plan->podpozicijaRadova ? trim(($plan->podpozicijaRadova->sifra ?? '') . ' ' . ($plan->podpozicijaRadova->naziv ?? '')) : null,
                                ]));
                            @endphp
                            @php
                                $kolicinaText = $plan->kolicina !== null
                                    ? rtrim(rtrim(number_format((float) $plan->kolicina, 3, ',', '.'), '0'), ',')
                                    : '';
                            @endphp
                            <option
                                value="{{ $plan->id }}"
                                data-jedinica-mere="{{ e($plan->jedinica_mere ?? '') }}"
                                data-kolicina="{{ $kolicinaText }}"
                                @selected(!empty($focusPlanId) && (int) $focusPlanId === (int) $plan->id)
                            >
                                {{ $plan->sifra_ugovaranja ?: ('Plan #' . $plan->id) }} — {{ $kat ?: ($plan->opis ?: 'Bez opisa') }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">
                        Izaberite postojeću stavku plana da vidite već vezane stavke (čekirane).
                        Zatim čekirajte dodatne stavke i sačuvajte — <strong>postojeće veze ostaju</strong> (samo se dodaju nove).
                        Ako ne izaberete plan, <strong>Dodaj na plan</strong> kreira novu stavku plana.
                    </div>
                </div>
                <div class="col-lg-3">
                    <div class="small text-muted">Izabrano stavki: <strong id="selectedCount">0</strong></div>
                    <div class="small text-muted">
                        Zbir planirane vrednosti:
                        <strong id="selectedValue">0,00</strong>
                        <span class="text-muted">{{ $currency ?: '—' }}</span>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" id="autoSuggestToggle" checked>
                        <label class="form-check-label small" for="autoSuggestToggle">Auto-selektuj predloge</label>
                    </div>
                </div>
                <div class="col-lg-2 d-grid">
                    <button id="assignBtn" class="btn btn-sm btn-outline-dark btn-sm" type="button" disabled>Dodaj na plan</button>
                </div>
            </div>
            <div id="assignMsg" class="small text-muted mt-2"></div>
        </div>
    </div>

    <!-- Modal: Dodaj na plan (opcije + pregled selekcije) -->
    <div class="modal fade" id="assignPlanModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="assignModalTitle">Dodaj na plan podugovaranja</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Tip</label>
                            <select id="assign_tip" class="form-select">
                                <option value="">—</option>
                                <option value="rad">Rad</option>
                                <option value="materijal">Materijal</option>
                                <option value="radimaterijal">Rad i materijal</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-none assign-material-field">
                            <label class="form-label">Jedinica mere</label>
                            <input type="text" id="assign_jedinica_mere" class="form-control" placeholder="npr. m2, m3, kom">
                        </div>
                        <div class="col-md-4 d-none assign-material-field">
                            <label class="form-label">Količina</label>
                            <input type="text" id="assign_kolicina" class="form-control text-end" inputmode="decimal" placeholder="npr. 1.234,56">
                            <div class="form-text">Format: tačka za hiljade, zarez za decimale.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Redni broj predmera</label>
                            <input type="text" id="assign_predmer_rb" class="form-control" placeholder="npr. 1.2.15">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Krajnji datum podugovaranja</label>
                            <input type="date" id="assign_krajnji_datum" class="form-control">
                        </div>
                        <div class="col-12">
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" id="assign_dopunska_ponuda">
                                <label class="form-check-label" for="assign_dopunska_ponuda">Dopunska ponuda</label>
                            </div>
                        </div>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="fw-semibold">Izabrane stavke dinamike (<span id="assignModalCount">0</span>)</div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="assignModalUncheckAll">Odčekiraj sve</button>
                    </div>
                    <div class="mt-2 border rounded" style="max-height: 280px; overflow:auto;">
                        <ul class="list-group list-group-flush" id="assignModalList">
                            <li class="list-group-item text-muted small">Nema selektovanih stavki.</li>
                        </ul>
                    </div>
                    <div class="small text-muted mt-2">
                        Podrazumevano se čekirane stavke <strong>dodaju</strong> na plan; već vezane ostaju.
                    </div>
                    <div class="form-check mt-2" id="assignRemoveUncheckedWrap">
                        <input class="form-check-input" type="checkbox" id="assign_remove_unchecked">
                        <label class="form-check-label text-danger" for="assign_remove_unchecked">
                            Ukloni sa plana stavke koje nisu čekirane (puna zamena selekcije)
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                    <button type="button" class="btn btn-primary" id="assignModalConfirm">Potvrdi</button>
                </div>
            </div>
        </div>
    </div>

    @forelse($stavkePoFazama as $faza => $stavke)
        @php
            $fazaKey = md5($faza);
            $zbirVrednosti = $stavke->sum(function ($s) {
                return (float) ($s->planirana_vrednost_radova ?? 0);
            });
            $fazaCount = $stavke->count();
            $predlogThreshold = 8;
            $predloziFazaSelectAll = $fazaCount >= $predlogThreshold;
            $grupeCounts = $stavke
                ->groupBy(function ($s) {
                    return (string) ($s->grupa_radova_id ?? 0);
                })
                ->map(function ($items) {
                    $first = $items->first();
                    $label = 'Bez grupe';
                    if (!empty($first?->grupaRadova)) {
                        $label = trim(($first->grupaRadova->sifra ?? '') . ' ' . ($first->grupaRadova->naziv ?? ''));
                    }
                    return [
                        'count' => $items->count(),
                        'label' => $label !== '' ? $label : 'Bez grupe',
                    ];
                });
        @endphp

        <div class="card mb-3 alert alert-success">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <strong>{{ $faza }}</strong>
                    <span class="text-muted small">({{ $stavke->count() }} stavki)</span>
                    @if($predloziFazaSelectAll)
                        <span class="badge bg-warning text-dark ms-1">Predlog: selektuj sve</span>
                    @endif
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="small text-muted">
                        Zbir planirane vrednosti:
                        <strong>{{ number_format($zbirVrednosti, 2, ',', '.') }}</strong>
                        <span class="text-muted">{{ $currency ?: '—' }}</span>
                    </div>
                    <div class="form-check m-0">
                        <input
                            class="form-check-input faza-select-all"
                            type="checkbox"
                            id="faza_{{ $fazaKey }}"
                            data-suggested="{{ $predloziFazaSelectAll ? '1' : '0' }}"
                        >
                        <label class="form-check-label small" for="faza_{{ $fazaKey }}">Sve iz faze</label>
                    </div>
                </div>
            </div>
            @if($grupeCounts->isNotEmpty())
                <div class="px-3 py-2 border-bottom bg-success">
                    <div class="small text-muted mb-1">Brzi odabir po grupi radova:</div>
                    <div class="d-flex flex-wrap gap-2 text-dark large font-weight-bold">
                        @foreach($grupeCounts as $grupaId => $g)
                            @php
                                $grupaPredlog = ($g['count'] ?? 0) >= $predlogThreshold;
                            @endphp
                            <div class="form-check form-check-inline m-0">
                                <input
                                    class="form-check-input grupa-select-all"
                                    type="checkbox"
                                    id="grupa_{{ $fazaKey }}_{{ $grupaId }}"
                                    data-faza="{{ $fazaKey }}"
                                    data-grupa="{{ $grupaId }}"
                                    data-suggested="{{ $grupaPredlog ? '1' : '0' }}"
                                >
                                <label class="form-check-label small" for="grupa_{{ $fazaKey }}_{{ $grupaId }}">
                                    {{ $g['label'] }} ({{ $g['count'] }})
                                    @if($grupaPredlog)
                                        <span class="badge bg-light text-dark border ms-1">predlog</span>
                                    @endif
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-success">
                            <tr>
                                <th style="width:40px;"></th>
                                <th>Šifra</th>
                                <th>Opis radova</th>
                                <th>Kategorija</th>
                                <th>Napomena</th>
                                <th>Početak IR</th>
                                <th>Kraj IR</th>
                                <th>Dodeljeno</th>
                                <th>Status</th>
                                <th class="text-end">Planirana vrednost</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stavke as $stavka)
                                @php
                                    $kategorija = implode(' / ', array_filter([
                                        $stavka->grupaRadova ? ($stavka->grupaRadova->sifra . ' ' . $stavka->grupaRadova->naziv) : null,
                                        $stavka->vrstaRadova ? ($stavka->vrstaRadova->sifra . ' ' . $stavka->vrstaRadova->naziv) : null,
                                        $stavka->pozicijaRadova ? ($stavka->pozicijaRadova->sifra . ' ' . $stavka->pozicijaRadova->naziv) : null,
                                        $stavka->podpozicijaRadova ? ($stavka->podpozicijaRadova->sifra . ' ' . $stavka->podpozicijaRadova->naziv) : null,
                                    ]));
                                @endphp
                                <tr class="dinamika-row"
                                    data-opis="{{ mb_strtolower((string) ($stavka->opis_radova ?? '')) }}"
                                    data-value="{{ (float) ($stavka->planirana_vrednost_radova ?? 0) }}">
                                    <td class="text-center">
                                        <input
                                            type="checkbox"
                                            class="form-check-input dinamika-select"
                                            value="{{ $stavka->id }}"
                                            data-faza="{{ $fazaKey }}"
                                            data-grupa="{{ (string) ($stavka->grupa_radova_id ?? 0) }}"
                                            data-plan-ids="{{ implode(',', $stavka->assigned_plan_ids ?? []) }}"
                                        >
                                    </td>
                                    <td>{{ $stavka->sifra_ugovaranja ?? $stavka->sifra ?? '-' }}</td>
                                    <td>
                                        <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka, 'compact' => true])</div>
                                        {{ \Illuminate\Support\Str::limit((string) $stavka->opis_radova, 90) ?: '-' }}
                                    </td>
                                    <td>{{ $kategorija ?: '-' }}</td>
                                    <td>{{ $stavka->napomene ?: '-' }}</td>
                                    <td>{{ $stavka->pocetak_ir ? \Carbon\Carbon::parse($stavka->pocetak_ir)->format('d.m.Y') : '-' }}</td>
                                    <td>{{ $stavka->kraj_ir ? \Carbon\Carbon::parse($stavka->kraj_ir)->format('d.m.Y') : '-' }}</td>
                                    <td>
                                        @if(!empty($stavka->assigned_izvodjenje))
                                            <span class="badge bg-primary">Izvođenje</span>
                                        @endif
                                        @if(!empty($stavka->assigned_nabavka))
                                            <span class="badge bg-success">Nabavka</span>
                                        @endif
                                        @if(empty($stavka->assigned_izvodjenje) && empty($stavka->assigned_nabavka))
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $stavka->status_aktivnosti ?? '-' }}</td>
                                    <td class="text-end">
                                        @if($stavka->planirana_vrednost_radova !== null && (float) $stavka->planirana_vrednost_radova > 0)
                                            <div>{{ number_format((float) $stavka->planirana_vrednost_radova, 2, ',', '.') }}</div>
                                            @if((bool) ($stavka->planirana_vrednost_rucno ?? false))
                                                <span class="badge bg-secondary ms-1" title="Ručni unos">R</span>
                                            @endif
                                        @elseif($canManualValue)
                                            <div class="input-group input-group-sm justify-content-end" style="min-width: 190px;">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    class="form-control text-end manual-value-input"
                                                    data-id="{{ $stavka->id }}"
                                                    placeholder="Unesi vrednost"
                                                >
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-primary manual-value-save"
                                                    data-id="{{ $stavka->id }}"
                                                >Sačuvaj</button>
                                            </div>
                                        @else
                                            -
                                        @endif
                                        <div class="small text-muted mt-1">
                                            Investitor (uračunato):
                                            @if($stavka->investitor_uracunato_vrednost !== null && (float) $stavka->investitor_uracunato_vrednost > 0)
                                                <strong>{{ number_format((float) $stavka->investitor_uracunato_vrednost, 2, ',', '.') }}</strong>
                                            @else
                                                —
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @empty
        <div class="alert alert-warning mb-0">
            Nema stavki dinamike za prikaz.
        </div>
    @endforelse
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Defensive cleanup: if a Bootstrap modal backdrop gets stuck (often via bfcache/back navigation),
    // it can leave the whole page dimmed.
    function cleanupModalArtifacts() {
        try {
            const anyShownModal = document.querySelector('.modal.show');
            if (anyShownModal) return;
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
            document.querySelectorAll('.modal-backdrop').forEach((b) => b.remove());
        } catch (e) {}
    }

    cleanupModalArtifacts();
    // Some browsers restore pages from cache without firing DOMContentLoaded again.
    window.addEventListener('pageshow', cleanupModalArtifacts);
    // Also re-run shortly after load in case scripts insert backdrop later.
    setTimeout(cleanupModalArtifacts, 200);

    const filterInput = document.getElementById('opisFilter');
    const togglePrikaziDodeljene = document.getElementById('togglePrikaziDodeljene');
    const selectedCountEl = document.getElementById('selectedCount');
    const selectedValueEl = document.getElementById('selectedValue');
    const planSelectEl = document.getElementById('planSelect');
    const assignBtn = document.getElementById('assignBtn');
    const assignMsg = document.getElementById('assignMsg');
    const autoSuggestToggle = document.getElementById('autoSuggestToggle');

    const assignModalEl = document.getElementById('assignPlanModal');
    const assignModalList = document.getElementById('assignModalList');
    const assignModalCount = document.getElementById('assignModalCount');
    const assignModalUncheckAll = document.getElementById('assignModalUncheckAll');
    const assignModalConfirm = document.getElementById('assignModalConfirm');
    const assignTipEl = document.getElementById('assign_tip');
    const assignMaterialFields = Array.from(document.querySelectorAll('.assign-material-field'));
    const assignJedinicaMereEl = document.getElementById('assign_jedinica_mere');
    const assignKolicinaEl = document.getElementById('assign_kolicina');
    const assignPredmerEl = document.getElementById('assign_predmer_rb');
    const assignKrajnjiEl = document.getElementById('assign_krajnji_datum');
    const assignDopunskaEl = document.getElementById('assign_dopunska_ponuda');

    const assignModalTitle = document.getElementById('assignModalTitle');
    const dinamikaIdsByPlan = @json($dinamikaIdsByPlan ?? new \stdClass());
    const focusPlanIdInit = @json($focusPlanId ?? null);

    let assignModal = null;
    if (assignModalEl && window.bootstrap) {
        assignModal = new bootstrap.Modal(assignModalEl);
    }

    function formatRs(value) {
        return Number(value || 0).toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function parseRsNumber(value) {
        const raw = String(value || '').trim().replace(/\s+/g, '');
        if (!raw) return null;
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/.test(raw)) return NaN;
        return Number(raw.replace(/\./g, '').replace(',', '.'));
    }

    function formatRsQuantity(value) {
        const parsed = parseRsNumber(value);
        if (parsed === null) return '';
        if (!isFinite(parsed)) return value;
        return parsed.toLocaleString('sr-RS', { maximumFractionDigits: 3 });
    }

    function toggleMaterialFields() {
        const isMaterial = assignTipEl && assignTipEl.value === 'materijal';
        assignMaterialFields.forEach(function (el) {
            el.classList.toggle('d-none', !isMaterial);
        });
    }

    function getSelectedCheckboxes() {
        return Array.from(document.querySelectorAll('.dinamika-select:checked'));
    }

    function getSelectedPlanId() {
        return planSelectEl ? String(planSelectEl.value || '') : '';
    }

    function linkedIdsForPlan(planId) {
        if (!planId) return [];
        const raw = dinamikaIdsByPlan[planId] || dinamikaIdsByPlan[String(planId)] || [];
        return raw.map(function (id) { return String(id); });
    }

    function updateAssignButtonLabel() {
        const planId = getSelectedPlanId();
        const editing = !!planId;
        if (assignBtn) {
            assignBtn.textContent = editing ? 'Dodaj / izmeni veze sa planom' : 'Dodaj na plan';
        }
        if (assignModalTitle) {
            assignModalTitle.textContent = editing
                ? 'Dodavanje stavki na postojeći plan'
                : 'Dodaj na plan podugovaranja';
        }
        if (assignModalConfirm) {
            assignModalConfirm.textContent = editing ? 'Sačuvaj' : 'Potvrdi dodavanje';
        }
        const removeWrap = document.getElementById('assignRemoveUncheckedWrap');
        if (removeWrap) {
            removeWrap.classList.toggle('d-none', !editing);
        }
    }

    function updateSelectionSummary() {
        const selected = getSelectedCheckboxes();
        const count = selected.length;
        const total = selected.reduce((sum, cb) => {
            const row = cb.closest('.dinamika-row');
            return sum + Number((row && row.dataset.value) || 0);
        }, 0);
        if (selectedCountEl) selectedCountEl.textContent = String(count);
        if (selectedValueEl) selectedValueEl.textContent = formatRs(total);
        const planId = getSelectedPlanId();
        // Nova stavka: treba bar 1; izmena postojećeg plana: dozvoli i 0 (skidanje svih)
        if (assignBtn) assignBtn.disabled = planId ? false : (count < 1);
        updateAssignButtonLabel();
    }

    function applyPlanLinkedSelection(planId, opts) {
        const options = opts || {};
        const linked = linkedIdsForPlan(planId);
        const linkedSet = new Set(linked);
        // merge=true: ne diraj već čekirane (npr. nove stavke koje korisnik želi da doda)
        const merge = !!options.merge;

        document.querySelectorAll('.dinamika-select').forEach(function (cb) {
            const id = String(cb.value);
            if (linkedSet.has(id)) {
                cb.checked = true;
            } else if (!merge) {
                cb.checked = false;
            }
        });

        // Ako neke vezane stavke nisu u DOM-u (sakrivene filterom), učitaj ih
        if (planId && linked.length > 0 && !options.skipReload) {
            const missing = linked.filter(function (id) {
                return !document.querySelector('.dinamika-select[value="' + id + '"]');
            });
            if (missing.length > 0) {
                const params = new URLSearchParams(window.location.search);
                params.set('plan_id', planId);
                // prikaži sve dodeljene da bi korisnik video i ostale, ili bar focus plan items
                params.set('prikazi_dodeljene', '1');
                window.location.search = params.toString();
                return false;
            }
        }

        updateSelectionSummary();
        if (assignMsg) {
            if (!planId) {
                assignMsg.textContent = '';
            } else if (linked.length > 0) {
                assignMsg.textContent = 'Čekirano ' + linked.length + ' već vezanih stavki. Čekirajte dodatne i sačuvajte — postojeće veze se ne skidaju. Za skidanje uključite opciju u modalu.';
                assignMsg.className = 'small text-primary mt-2';
            } else {
                assignMsg.textContent = 'Ova stavka plana još nema vezanih stavki dinamike — čekirajte stavke i sačuvajte.';
                assignMsg.className = 'small text-muted mt-2';
            }
        }
        return true;
    }

    function renderAssignModalList() {
        if (!assignModalList) return;
        const selected = getSelectedCheckboxes();
        if (assignModalCount) assignModalCount.textContent = String(selected.length);
        assignModalList.innerHTML = '';

        if (selected.length < 1) {
            const li = document.createElement('li');
            li.className = 'list-group-item text-muted small';
            const removeEl = document.getElementById('assign_remove_unchecked');
            if (getSelectedPlanId() && removeEl && removeEl.checked) {
                li.textContent = 'Nema selektovanih stavki — čuvanjem ćete skinuti sve veze sa ovog plana.';
            } else if (getSelectedPlanId()) {
                li.textContent = 'Nema selektovanih stavki za dodavanje. Čekirajte nove stavke ili uključite opciju uklanjanja.';
            } else {
                li.textContent = 'Nema selektovanih stavki.';
            }
            assignModalList.appendChild(li);
            return;
        }

        selected.forEach(function (cb) {
            const row = cb.closest('tr');
            const sifra = row ? (row.children[1]?.textContent || '').trim() : '';
            const opis = row ? (row.children[2]?.textContent || '').trim() : '';

            const li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-start gap-2';
            li.dataset.id = cb.value;
            li.innerHTML = `
                <div>
                    <div class="fw-semibold">${sifra || ('#' + cb.value)}</div>
                    <div class="small text-muted">${opis || ''}</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger">Odčekiraj</button>
            `;
            li.querySelector('button').addEventListener('click', function () {
                cb.checked = false;
                updateSelectionSummary();
                renderAssignModalList();
            });
            assignModalList.appendChild(li);
        });
    }

    if (filterInput) {
        filterInput.addEventListener('input', function () {
            const q = (this.value || '').trim().toLowerCase();
            document.querySelectorAll('.dinamika-row').forEach(function (row) {
                const opis = row.dataset.opis || '';
                row.style.display = (!q || opis.includes(q)) ? '' : 'none';
            });
        });
    }

    if (togglePrikaziDodeljene) {
        togglePrikaziDodeljene.addEventListener('change', function () {
            const params = new URLSearchParams(window.location.search);
            if (this.checked) params.set('prikazi_dodeljene', '1');
            else params.delete('prikazi_dodeljene');
            const planId = getSelectedPlanId();
            if (planId) params.set('plan_id', planId);
            else params.delete('plan_id');
            window.location.search = params.toString();
        });
    }

    document.querySelectorAll('.dinamika-select').forEach(function (cb) {
        cb.addEventListener('change', updateSelectionSummary);
    });

    document.querySelectorAll('.faza-select-all').forEach(function (masterCb) {
        masterCb.addEventListener('change', function () {
            const fazaKey = (this.id || '').replace('faza_', '');
            document.querySelectorAll('.dinamika-select[data-faza="' + fazaKey + '"]').forEach(function (cb) {
                cb.checked = masterCb.checked;
            });
            updateSelectionSummary();
        });
    });

    document.querySelectorAll('.grupa-select-all').forEach(function (groupCb) {
        groupCb.addEventListener('change', function () {
            const faza = this.dataset.faza || '';
            const grupa = this.dataset.grupa || '';
            document.querySelectorAll('.dinamika-select[data-faza="' + faza + '"][data-grupa="' + grupa + '"]').forEach(function (cb) {
                cb.checked = groupCb.checked;
            });
            updateSelectionSummary();
        });
    });

    // Predlog selekta: samo vizuelni podsticaj - ne checkira automatski.
    document.querySelectorAll('.faza-select-all[data-suggested="1"], .grupa-select-all[data-suggested="1"]').forEach(function (cb) {
        const label = document.querySelector('label[for="' + cb.id + '"]');
        if (label) {
            label.classList.add('fw-semibold');
            label.classList.add('text-primary');
        }
    });

    function runAutoSuggestSelection() {
        const suggestedGroupCbs = Array.from(document.querySelectorAll('.grupa-select-all[data-suggested="1"]'));
        const fazeWithSuggestedGroups = new Set(suggestedGroupCbs.map(cb => cb.dataset.faza || ''));

        suggestedGroupCbs.forEach(function (cb) {
            cb.checked = true;
            const faza = cb.dataset.faza || '';
            const grupa = cb.dataset.grupa || '';
            document.querySelectorAll('.dinamika-select[data-faza="' + faza + '"][data-grupa="' + grupa + '"]').forEach(function (itemCb) {
                itemCb.checked = true;
            });
        });

        document.querySelectorAll('.faza-select-all[data-suggested="1"]').forEach(function (cb) {
            const faza = (cb.id || '').replace('faza_', '');
            if (!fazeWithSuggestedGroups.has(faza)) {
                cb.checked = true;
                document.querySelectorAll('.dinamika-select[data-faza="' + faza + '"]').forEach(function (itemCb) {
                    itemCb.checked = true;
                });
            }
        });
    }

    if (autoSuggestToggle) {
        const stored = localStorage.getItem('planPodugovaranjaAutoSuggest');
        const autoEnabled = stored === null ? true : stored === '1';
        autoSuggestToggle.checked = autoEnabled;

        autoSuggestToggle.addEventListener('change', function () {
            localStorage.setItem('planPodugovaranjaAutoSuggest', this.checked ? '1' : '0');
        });

        // Auto-predlog samo kad nije u režimu izmene postojećeg plana
        if (autoEnabled && !focusPlanIdInit && !getSelectedPlanId()) {
            runAutoSuggestSelection();
        }
    }

    if (planSelectEl) {
        planSelectEl.addEventListener('change', function () {
            const planId = getSelectedPlanId();
            const selectedOption = planSelectEl.options[planSelectEl.selectedIndex];
            if (selectedOption && assignJedinicaMereEl) {
                assignJedinicaMereEl.value = selectedOption.dataset.jedinicaMere || '';
            }
            if (selectedOption && assignKolicinaEl) {
                assignKolicinaEl.value = selectedOption.dataset.kolicina || '';
            }

            if (!planId) {
                document.querySelectorAll('.dinamika-select').forEach(function (cb) { cb.checked = false; });
                if (assignMsg) {
                    assignMsg.textContent = '';
                    assignMsg.className = 'small text-muted mt-2';
                }
                updateSelectionSummary();
                return;
            }

            // merge: zadrži već čekirane (nove) stavke + obavezno čekiraj već vezane
            applyPlanLinkedSelection(planId, { merge: true });
        });
    }

    if (assignTipEl) {
        assignTipEl.addEventListener('change', toggleMaterialFields);
        toggleMaterialFields();
    }

    if (assignKolicinaEl) {
        assignKolicinaEl.addEventListener('blur', function () {
            this.value = formatRsQuantity(this.value);
        });
    }

    if (assignBtn) {
        assignBtn.addEventListener('click', function () {
            const planId = getSelectedPlanId();
            const count = getSelectedCheckboxes().length;
            if (!planId && count < 1) {
                if (assignMsg) assignMsg.textContent = 'Izaberite bar jednu stavku dinamike.';
                return;
            }
            renderAssignModalList();
            if (assignModal) assignModal.show();
        });
    }

    if (assignModalUncheckAll) {
        assignModalUncheckAll.addEventListener('click', function () {
            getSelectedCheckboxes().forEach(function (cb) { cb.checked = false; });
            updateSelectionSummary();
            renderAssignModalList();
        });
    }

    const assignRemoveUncheckedEl = document.getElementById('assign_remove_unchecked');
    if (assignRemoveUncheckedEl) {
        assignRemoveUncheckedEl.addEventListener('change', function () {
            renderAssignModalList();
        });
    }

    if (assignModalConfirm) {
        assignModalConfirm.addEventListener('click', async function () {
            const selected = getSelectedCheckboxes().map(cb => cb.value);
            const planId = getSelectedPlanId();
            const removeUncheckedEl = document.getElementById('assign_remove_unchecked');
            const removeUnchecked = !!(planId && removeUncheckedEl && removeUncheckedEl.checked);
            if (!planId && selected.length < 1) {
                renderAssignModalList();
                return;
            }
            if (planId && selected.length < 1 && !removeUnchecked) {
                renderAssignModalList();
                if (assignMsg) assignMsg.textContent = 'Čekirajte stavke koje želite da dodate, ili uključite opciju uklanjanja.';
                return;
            }

            const fd = new FormData();
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
            if (planId) fd.append('plan_id', planId);

            const linked = planId ? linkedIdsForPlan(planId).map(String) : [];
            const visibleSet = new Set(
                Array.from(document.querySelectorAll('.dinamika-select')).map(function (cb) { return String(cb.value); })
            );
            // removeUnchecked već izračunat iznad

            let desiredIds;
            if (!planId) {
                desiredIds = selected.map(String);
            } else if (removeUnchecked) {
                // Puna zamena: čekirane + nevidljive već vezane (van filtera)
                const preserveHidden = linked.filter(function (id) { return !visibleSet.has(id); });
                desiredIds = Array.from(new Set(selected.map(String).concat(preserveHidden)));
            } else {
                // Samo dodavanje: pošalji čekirane; server neće skidati postojeće
                desiredIds = selected.map(String);
            }
            desiredIds.forEach(function (id) { fd.append('dinamika_ids[]', id); });
            fd.append('remove_unchecked', removeUnchecked ? '1' : '0');

            if (assignTipEl && assignTipEl.value) fd.append('tip_angazovanja', assignTipEl.value);
            if (assignTipEl && assignTipEl.value === 'materijal') {
                if (assignKolicinaEl) {
                    const parsedKolicina = parseRsNumber(assignKolicinaEl.value);
                    if (assignKolicinaEl.value.trim() !== '' && !isFinite(parsedKolicina)) {
                        if (assignMsg) assignMsg.textContent = 'Količina mora biti u formatu 1.234,56 (tačka za hiljade, zarez za decimale).';
                        return;
                    }
                    fd.append('kolicina', assignKolicinaEl.value.trim());
                }
                if (assignJedinicaMereEl) fd.append('jedinica_mere', assignJedinicaMereEl.value.trim());
            }
            if (assignPredmerEl && assignPredmerEl.value) fd.append('predmer_rb', assignPredmerEl.value.trim());
            if (assignKrajnjiEl && assignKrajnjiEl.value) fd.append('krajnji_datum_podugovaranja', assignKrajnjiEl.value);
            if (assignDopunskaEl && assignDopunskaEl.checked) fd.append('dopunska_ponuda', '1');

            try {
                assignModalConfirm.disabled = true;
                if (assignMsg) assignMsg.textContent = planId ? 'Čuvanje veze sa planom...' : 'Dodavanje stavki na plan...';
                const res = await fetch('{{ route("plan.podugovaranja.assign-dinamika", $project->id) }}', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const txt = await res.text();
                let json = null;
                try { json = txt ? JSON.parse(txt) : null; } catch (e) {}
                if (!res.ok) {
                    const err = (json && (json.error || json.message)) ? (json.error || json.message) : ('HTTP ' + res.status);
                    throw new Error(err);
                }
                if (assignModal) assignModal.hide();
                if (assignMsg) assignMsg.textContent = planId
                    ? 'Veza stavki dinamike sa planom je sačuvana.'
                    : 'Kreirana je nova stavka plana i stavke su dodeljene.';
                const savedPlanId = (json && json.plan_id) ? String(json.plan_id) : planId;
                setTimeout(function () {
                    const params = new URLSearchParams(window.location.search);
                    if (savedPlanId) params.set('plan_id', savedPlanId);
                    params.set('prikazi_dodeljene', '1');
                    window.location.search = params.toString();
                }, 500);
            } catch (e) {
                if (assignMsg) assignMsg.textContent = 'Greška: ' + (e && e.message ? e.message : 'nepoznato');
                assignModalConfirm.disabled = false;
            }
        });
    }

    document.querySelectorAll('.manual-value-save').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const id = this.dataset.id;
            const input = document.querySelector('.manual-value-input[data-id="' + id + '"]');
            const raw = input ? input.value : '';
            const value = raw === '' ? NaN : Number(raw);
            if (!isFinite(value) || value < 0) {
                if (assignMsg) assignMsg.textContent = 'Unesite ispravnu planiranu vrednost (>= 0).';
                return;
            }

            const fd = new FormData();
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
            fd.append('dinamika_id', id);
            fd.append('planirana_vrednost_radova', String(value));

            try {
                btn.disabled = true;
                if (assignMsg) assignMsg.textContent = 'Čuvanje ručne vrednosti...';
                const res = await fetch('{{ route("plan.podugovaranja.manualna-vrednost", $project->id) }}', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const txt = await res.text();
                let json = null;
                try { json = txt ? JSON.parse(txt) : null; } catch (e) {}
                if (!res.ok) {
                    const err = (json && (json.error || json.message)) ? (json.error || json.message) : ('HTTP ' + res.status);
                    throw new Error(err);
                }
                if (assignMsg) assignMsg.textContent = 'Ručna vrednost sačuvana (oznaka R).';
                setTimeout(function () { window.location.reload(); }, 500);
            } catch (e) {
                btn.disabled = false;
                if (assignMsg) assignMsg.textContent = 'Greška: ' + (e && e.message ? e.message : 'nepoznato');
            }
        });
    });

    // Inicijalno: ako je plan već izabran (URL ili selected), čekiraj vezane stavke
    if (getSelectedPlanId()) {
        applyPlanLinkedSelection(getSelectedPlanId(), { skipReload: true });
    } else {
        updateSelectionSummary();
    }
});
</script>
@endif
@endsection
