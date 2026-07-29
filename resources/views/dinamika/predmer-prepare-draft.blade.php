@extends('layouts.app')
@include('layouts.navigation')
@section('content')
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
        </div>
        <div class="d-flex gap-2">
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
        $total = count($stavke);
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
                Napomena: prvi deo pre zareza = faza podugovaranja. AI predlog kategorije je informativan dok ne odobrite novu u šifarniku.
            </span>
        </div>
    @endif

    <div class="alert alert-info py-2 small">
        Stavki za dinamiku: <strong>{{ $total }}</strong>
        (samo tip <code>stavka</code>). Opis, kategorije (pretraga ili grupa → vrsta → pozicija → podpozicija), JM, količina i cena se čuvaju u draftu i prenose u dinamiku.
        Tipovi: Rad {{ $byTip['rad'] }} · Materijal {{ $byTip['materijal'] }} · RiM {{ $byTip['radimaterijal'] }}.
        @if(!empty($meta['loaded_sheets']))
            <span class="d-block mt-1">Sheet-ovi:
                @foreach($meta['loaded_sheets'] as $name => $cnt)
                    <span class="badge bg-light text-dark me-1">{{ $name }} ({{ $cnt }})</span>
                @endforeach
            </span>
        @endif
    </div>

    @if($sources->count())
        <div class="card mb-3">
            <div class="card-body py-2">
                <div class="small fw-semibold mb-2">Preview po izvorima</div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-dark js-source-filter" data-source="all">Sve stavke</button>
                    @foreach($sources as $source)
                        <button type="button" class="btn btn-sm btn-outline-secondary js-source-filter" data-source="{{ $source->source_key }}">
                            {{ $source->source_sheet ?: 'Sheet' }}
                            <span class="text-muted">({{ $source->row_count }})</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('dinamika.predmer-prepare.propose', [$project, $draft]) }}" id="predmer-propose-form">
        @csrf

        <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-all">Označi sve</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-none">Poništi</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-create">Samo „kreiraj”</button>
            <span class="vr mx-1"></span>
            <span class="small text-muted">Bulk tip za označene:</span>
            <button type="button" class="btn btn-sm btn-outline-primary js-bulk-tip" data-tip="rad">Rad</button>
            <button type="button" class="btn btn-sm btn-outline-warning js-bulk-tip" data-tip="materijal">Materijal</button>
            <button type="button" class="btn btn-sm btn-outline-success js-bulk-tip" data-tip="radimaterijal">RiM</button>
            <button type="submit" class="btn btn-primary btn-sm ms-auto"
                    onclick="return confirm('Kreirati novu draft verziju dinamike od označenih stavki?');">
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

        <div class="table-responsive border rounded" style="max-height: 70vh; overflow:auto;">
            <table class="table table-sm table-striped align-middle mb-0" style="font-size: 12px;">
                <thead class="table-light sticky-top">
                    <tr>
                        <th style="width:36px;"></th>
                        <th>#</th>
                        <th>Šifra</th>
                        <th style="min-width:180px;">Opis</th>
                        <th style="min-width:150px;">Pretraga kat.</th>
                        <th style="min-width:130px;">Grupa</th>
                        <th style="min-width:130px;">Vrsta</th>
                        <th style="min-width:130px;">Pozicija</th>
                        <th style="min-width:130px;">Podpozicija</th>
                        <th>JM</th>
                        <th style="min-width:100px;">Količina</th>
                        <th style="min-width:100px;">Cena</th>
                        <th style="min-width:110px;">Ukupno</th>
                        <th style="min-width:130px;">Tip (Rad/Mat/RiM)</th>
                        <th style="min-width:120px;">Akcija</th>
                        <th style="min-width:160px;">Napomena (faza, …)</th>
                        <th>AI</th>
                        <th>Match dinamika</th>
                        <th>Score</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($stavke as $row)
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
                        $aiStatus = $row['ai_status'] ?? '';
                        $aiPredlog = $row['ai_predlog_nova_kategorija'] ?? '';
                    @endphp
                    <tr data-source-key="{{ (($row['file_path'] ?? '') && ($row['source_sheet'] ?? '')) ? (($row['file_path'] ?? '').'::'.($row['source_sheet'] ?? '')) : '' }}">
                        <td>
                            <input type="checkbox" class="form-check-input js-row-sel" name="selected[]" value="{{ $idx }}"
                                   data-action="{{ $action }}" checked>
                        </td>
                        <td class="text-muted">{{ $row['sort_index'] ?? ($idx + 1) }}</td>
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
                                <option value="link" @selected($action === 'link') @disabled(empty($row['match_dinamika_id']))>Poveži postojeće</option>
                                <option value="skip" @selected($action === 'skip')>Preskoči</option>
                            </select>
                            @if(!empty($row['match_dinamika_id']))
                                <input type="hidden" name="rows[{{ $idx }}][match_dinamika_id]" value="{{ $row['match_dinamika_id'] }}">
                            @endif
                        </td>
                        <td>
                            <textarea name="rows[{{ $idx }}][napomene]"
                                      class="form-control form-control-sm"
                                      rows="2"
                                      placeholder="Faza 1, lokacija…"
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
                        <td class="small">
                            @if(!empty($row['match_label']))
                                {{ $row['match_label'] }}
                            @else
                                <span class="text-muted">nema</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $score >= 75 ? 'bg-success' : ($score >= 40 ? 'bg-warning text-dark' : 'bg-light text-dark') }}">
                                {{ $score }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="19" class="text-muted p-3">Nema stavki tipa „stavka” u draftu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const URL_VRSTE = @json(url('/ajax/vrste-radova'));
    const URL_POZ = @json(url('/ajax/pozicije-radova'));
    const URL_POD = @json(url('/ajax/podpozicije-radova'));

    const sels = () => [...document.querySelectorAll('.js-row-sel')];
    document.getElementById('sel-all')?.addEventListener('click', () => sels().forEach(c => c.checked = true));
    document.getElementById('sel-none')?.addEventListener('click', () => sels().forEach(c => c.checked = false));
    document.getElementById('sel-create')?.addEventListener('click', () => {
        sels().forEach(c => { c.checked = c.dataset.action === 'create'; });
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
            document.querySelectorAll('#predmer-propose-form tbody tr[data-source-key]').forEach(row => {
                const rowSource = row.dataset.sourceKey || '';
                row.style.display = (source === 'all' || rowSource === source) ? '' : 'none';
            });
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
            .then(function () { return loadPodpozicije(tr, item.podpozicija_radova_id || null); });
    }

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
        if (!grupa) return;
        grupa.addEventListener('change', function () { loadVrste(tr, null); });
        vrsta?.addEventListener('change', function () { loadPozicije(tr, null); });
        poz?.addEventListener('change', function () { loadPodpozicije(tr, null); });
    });

    const proposeForm = document.getElementById('predmer-propose-form');
    if (proposeForm) {
        proposeForm.addEventListener('submit', function () {
            proposeForm.querySelectorAll('.js-vrsta, .js-pozicija, .js-podpozicija').forEach(function (el) {
                if (el.disabled && el.value) el.disabled = false;
            });
        });
    }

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
