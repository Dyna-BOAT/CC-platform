@php
    $embed = $embed ?? false;
    $returnUrl = $returnUrl ?? null;
    $grupeRadova = $grupeRadova ?? collect();
    $vrsteByGrupa = ($vrste ?? collect())->groupBy('grupa_radova_id');
    $pozicijeByVrsta = ($pozicije ?? collect())->groupBy('vrsta_radova_id');
    $podpozicijeByPozicija = ($podpozicije ?? collect())->groupBy('pozicija_radova_id');
@endphp
<div class="js-predmer-kat-root">
    @if(! $embed)
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="mb-1">Priprema za izvođenje — predmer → kategorije</h4>
            <p class="text-muted small mb-0">
                Nije deo odobrenja ponude. Ovde se Excel stavke odobrene ponude vežu na šifarnik
                (grupa → vrsta → pozicija → podpozicija).
                Lista: <strong>#{{ $lista->id }}</strong>
                {{ $lista->poslovniPartner?->naziv ?? $lista->naziv_ponudjaca }}
                @if($lista->grupaRadova)
                    · grupa {{ $lista->grupaRadova->sifra }} {{ $lista->grupaRadova->naziv }}
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('plan.odobrena-ponuda.index', $project) }}" class="btn btn-sm btn-outline-secondary">← Ažuriranje odobrene ponude</a>
            <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-sm btn-outline-secondary">Priprema predmera (dinamika)</a>
        </div>
    </div>
    @else
    <p class="text-muted small">
        Excel pozicije ponude vežu se na kategorije radova (grupa → vrsta → pozicija → podpozicija).
        Kucaj šifru ili naziv da popuniš lanac. Matcher predlaže kategoriju ako je poklapanje ≥ 70.
        @if($lista->grupaRadova)
            Podrazumevana grupa: {{ $lista->grupaRadova->sifra }} {{ $lista->grupaRadova->naziv }}.
        @endif
    </p>
    @endif

    @if($extractError)
        <div class="alert alert-warning">
            <strong>
                @if($extractError->reason === 'missing') Nema Excela
                @elseif($extractError->reason === 'not_excel') Fajl nije Excel
                @elseif($extractError->reason === 'corrupt') Excel je oštećen
                @else Excel je prazan
                @endif
            </strong>
            <div>{{ $extractError->getMessage() }}</div>
            @if($extractError->ponuda['url'] ?? null)
                <a href="{{ $extractError->ponuda['url'] }}" target="_blank" rel="noopener" class="small">Otvori fajl</a>
            @endif
        </div>
    @endif

    @if($doc)
        <div class="alert {{ $rows->isNotEmpty() ? 'alert-success' : 'alert-light' }} border py-2 small">
            <strong>Odobrena ponuda:</strong>
            @if($doc->google_file_id)
                <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank" rel="noopener">{{ $doc->filename }}</a>
            @else
                {{ $doc->filename }}
            @endif
            <span class="text-muted">(Excel stavke ovog fajla)</span>
            @if($draft)
                · {{ $rows->count() }} stavki
            @endif
            <form method="POST" action="{{ route('plan.odobrena-ponuda.predmer-kategorije.reload', [$project, $lista]) }}" class="d-inline ms-2">
                @csrf
                @if($returnUrl)
                    <input type="hidden" name="return_url" value="{{ $returnUrl }}">
                @endif
                @if($doc)
                    <input type="hidden" name="dokument" value="{{ $doc->id }}">
                @endif
                <button type="submit" class="btn btn-sm btn-outline-primary">Ponovo učitaj Excel</button>
            </form>
        </div>
    @else
        <div class="alert alert-warning">Nema dokumenta na ovoj listi ponuda.</div>
    @endif

    <p class="small text-muted">
        POZ i šifra se čuvaju odvojeno (uparivanje sa predmerom: šifra → POZ/RB → opis).
        Grupa sa liste je početna, može se promeniti po stavci.
    </p>

    @if($rows->isNotEmpty())
        <form method="POST" action="{{ route('plan.odobrena-ponuda.predmer-kategorije.save', [$project, $lista]) }}">
            @csrf
            @if($returnUrl)
                <input type="hidden" name="return_url" value="{{ $returnUrl }}">
            @endif
            @if($doc)
                <input type="hidden" name="dokument" value="{{ $doc->id }}">
            @endif
            <div class="d-flex flex-wrap gap-2 align-items-end mb-2 js-kat-filters">
                <div>
                    <label class="form-label small mb-0">Pretraga stavki</label>
                    <input type="search" class="form-control form-control-sm js-kat-filter-q" placeholder="Šifra, POZ ili opis…" style="min-width:220px;">
                </div>
                <div>
                    <label class="form-label small mb-0">Grupa</label>
                    <select class="form-select form-select-sm js-kat-filter-grupa">
                        <option value="">Sve grupe</option>
                        @foreach($grupeRadova as $g)
                            <option value="{{ $g->id }}">{{ trim(($g->sifra ? $g->sifra.' ' : '').$g->naziv) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-check mb-1">
                    <input class="form-check-input js-kat-filter-unlinked" type="checkbox" id="kat-filter-unlinked">
                    <label class="form-check-label small" for="kat-filter-unlinked">Samo nepovezane</label>
                </div>
                <div class="small text-muted mb-1 js-kat-filter-count"></div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-2" style="font-size: 0.85rem;">
                    <thead class="table-light">
                        <tr>
                            <th style="min-width:70px;">POZ</th>
                            <th style="min-width:80px;">Šifra</th>
                            <th style="min-width:200px;">Opis</th>
                            <th>Jed.</th>
                            <th class="text-end" style="min-width:90px;">Ugovoreno</th>
                            <th style="min-width:160px;">Pretraga</th>
                            <th style="min-width:140px;">Grupa</th>
                            <th style="min-width:140px;">Vrsta</th>
                            <th style="min-width:140px;">Pozicija</th>
                            <th style="min-width:130px;">Podpozicija</th>
                            <th style="min-width:160px;">Predlog</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php
                                $rid = (int) $row->id;
                                $payload = is_array($row->row_payload) ? $row->row_payload : [];
                                $gId = (int) ($row->grupa_radova_id ?: $lista->grupa_radova_id);
                                $vId = (int) ($row->vrsta_radova_id ?? 0);
                                $pId = (int) ($row->pozicija_radova_id ?? 0);
                                $ppId = (int) ($row->podpozicija_radova_id ?? 0);
                                $opis = trim((string) ($row->opis_aktivnosti ?? ''));
                                $napomena = trim((string) ($row->napomene ?? ''));
                                $kolicina = $row->kolicina;
                                $poz = trim((string) ($row->pozicija_predmera ?? $payload['redni_broj_pozicije'] ?? ''));
                                $sifra = trim((string) ($row->sifra ?? ''));
                                $katScore = (int) ($payload['kat_score'] ?? 0);
                                $katAction = $payload['kat_match_action'] ?? '';
                                $katPredlog = trim((string) ($payload['kat_predlog'] ?? ''));
                                $katLabel = trim((string) ($payload['kat_label'] ?? ''));
                                $katCandidates = is_array($payload['kat_candidates'] ?? null) ? $payload['kat_candidates'] : [];
                                $best = $katCandidates[0] ?? null;
                                $linked = $vId > 0 || $pId > 0;
                            @endphp
                            <tr class="js-kat-row"
                                data-sifra="{{ $sifra }}"
                                data-poz="{{ $poz }}"
                                data-opis="{{ $opis }}"
                                data-grupa="{{ $gId }}"
                                data-linked="{{ $linked ? '1' : '0' }}">
                                <td>{{ $poz !== '' ? $poz : '—' }}</td>
                                <td>{{ $sifra !== '' ? $sifra : '—' }}</td>
                                <td style="max-width:260px;">
                                    {{ $opis !== '' ? $opis : '—' }}
                                    @if($napomena !== '')
                                        <div class="small text-muted">{{ $napomena }}</div>
                                    @endif
                                    <span class="badge bg-light text-dark border">odobrene pozicije</span>
                                </td>
                                <td>{{ $row->jedinica_mere ?: '—' }}</td>
                                <td class="text-end">
                                    @if($kolicina === null || $kolicina === '')
                                        —
                                    @else
                                        {{ number_format((float) $kolicina, 3, ',', '.') }}
                                    @endif
                                </td>
                                <td class="position-relative">
                                    <input type="text"
                                           class="form-control form-control-sm predmer-kategorija-search"
                                           autocomplete="off"
                                           placeholder="Šifra ili naziv (napredna pretraga kategorija)…">
                                    <ul class="list-group predmer-kategorija-results position-absolute mt-1 start-0 shadow-sm"
                                        style="z-index: 1080; max-height: 240px; overflow-y: auto; min-width: 280px; display: none;"></ul>
                                </td>
                                <td>
                                    <select name="rows[{{ $rid }}][grupa_radova_id]" class="form-select form-select-sm js-grupa">
                                        <option value="">—</option>
                                        @foreach($grupeRadova as $g)
                                            <option value="{{ $g->id }}" @selected($gId === (int) $g->id)>
                                                {{ \Illuminate\Support\Str::limit(trim(($g->sifra ? $g->sifra.' ' : '').$g->naziv), 36) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="rows[{{ $rid }}][vrsta_radova_id]" class="form-select form-select-sm js-vrsta" @disabled($gId <= 0)>
                                        <option value="">—</option>
                                        @foreach($vrsteByGrupa->get($gId) ?? [] as $v)
                                            <option value="{{ $v->id }}" @selected($vId === (int) $v->id)>
                                                {{ \Illuminate\Support\Str::limit(trim(($v->sifra ? $v->sifra.' ' : '').$v->naziv), 36) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="rows[{{ $rid }}][pozicija_radova_id]" class="form-select form-select-sm js-pozicija" @disabled($vId <= 0)>
                                        <option value="">—</option>
                                        @foreach($pozicijeByVrsta->get($vId) ?? [] as $p)
                                            <option value="{{ $p->id }}" @selected($pId === (int) $p->id)>
                                                {{ \Illuminate\Support\Str::limit(trim(($p->sifra ? $p->sifra.' ' : '').$p->naziv), 36) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="rows[{{ $rid }}][podpozicija_radova_id]" class="form-select form-select-sm js-podpozicija" @disabled($pId <= 0)>
                                        <option value="">—</option>
                                        @foreach($podpozicijeByPozicija->get($pId) ?? [] as $pp)
                                            <option value="{{ $pp->id }}" @selected($ppId === (int) $pp->id)>
                                                {{ \Illuminate\Support\Str::limit(trim(($pp->sifra ? $pp->sifra.' ' : '').$pp->naziv), 36) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    @if($katScore >= 70 && $katAction === 'link' && $katLabel !== '')
                                        <div class="small text-success">{{ \Illuminate\Support\Str::limit($katLabel, 70) }}
                                            <span class="badge bg-success">{{ $katScore }}</span>
                                        </div>
                                    @elseif($katScore >= 40 && $best)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-success js-kat-accept"
                                                data-grupa="{{ $best['grupa_radova_id'] ?? '' }}"
                                                data-vrsta="{{ $best['vrsta_radova_id'] ?? '' }}"
                                                data-pozicija="{{ $best['pozicija_radova_id'] ?? '' }}"
                                                data-podpozicija="{{ $best['podpozicija_radova_id'] ?? '' }}"
                                                data-label="{{ $best['label'] ?? '' }}">
                                            Prihvati ({{ $katScore }})
                                        </button>
                                        <div class="small text-muted mt-1">{{ \Illuminate\Support\Str::limit($best['label'] ?? $katPredlog, 70) }}</div>
                                    @elseif($katPredlog !== '')
                                        <div class="small text-muted">{{ \Illuminate\Support\Str::limit($katPredlog, 80) }}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" name="confirm" value="0" class="btn btn-outline-primary">Sačuvaj</button>
                <button type="submit" name="confirm" value="1" class="btn btn-success">Potvrdi povezivanje</button>
            </div>
        </form>
    @elseif(! $extractError && $doc)
        <div class="alert alert-info">Nema učitanih pozicija. Klikni „Ponovo učitaj Excel”.</div>
    @endif
</div>
<script>
    (function (root) {
        if (!root) return;
        const URL_VRSTE = @json(url('/ajax/vrste-radova'));
        const URL_POZ = @json(url('/ajax/pozicije-radova'));
        const URL_POD = @json(url('/ajax/podpozicije-radova'));
        const searchUrl = @json(route('ajax.search-kategorije'));

        function labelItem(item) {
            const sifra = item.sifra ? String(item.sifra) + ' ' : '';
            return (sifra + (item.naziv || item.name || '')).trim();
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
                sel.appendChild(o);
            });
            if (selectedId != null && selectedId !== '') sel.value = String(selectedId);
            sel.disabled = false;
        }
        function loadVrste(tr, selectedId) {
            const grupaId = tr.querySelector('.js-grupa')?.value || '';
            const vrsta = tr.querySelector('.js-vrsta');
            const poz = tr.querySelector('.js-pozicija');
            const pod = tr.querySelector('.js-podpozicija');
            resetSelect(vrsta, '—', !grupaId);
            resetSelect(poz, '—', true);
            resetSelect(pod, '—', true);
            tr.dataset.grupa = grupaId;
            if (!grupaId) return Promise.resolve();
            return fetch(URL_VRSTE + '/' + encodeURIComponent(grupaId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(r => r.json()).then(data => fillSelect(vrsta, data, '—', selectedId || null)).catch(() => {});
        }
        function loadPozicije(tr, selectedId) {
            const vrstaId = tr.querySelector('.js-vrsta')?.value || '';
            const poz = tr.querySelector('.js-pozicija');
            const pod = tr.querySelector('.js-podpozicija');
            resetSelect(poz, '—', !vrstaId);
            resetSelect(pod, '—', true);
            if (!vrstaId) return Promise.resolve();
            return fetch(URL_POZ + '/' + encodeURIComponent(vrstaId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(r => r.json()).then(data => fillSelect(poz, data, '—', selectedId || null)).catch(() => {});
        }
        function loadPodpozicije(tr, selectedId) {
            const pozId = tr.querySelector('.js-pozicija')?.value || '';
            const pod = tr.querySelector('.js-podpozicija');
            resetSelect(pod, '—', !pozId);
            if (!pozId) return Promise.resolve();
            return fetch(URL_POD + '/' + encodeURIComponent(pozId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(r => r.json()).then(data => fillSelect(pod, data, '—', selectedId || null)).catch(() => {});
        }
        function markLinked(tr) {
            const v = tr.querySelector('.js-vrsta')?.value || '';
            const p = tr.querySelector('.js-pozicija')?.value || '';
            tr.dataset.linked = (v || p) ? '1' : '0';
        }
        function applyKategorijaToRow(tr, item) {
            if (!tr || !item) return Promise.resolve();
            const grupa = tr.querySelector('.js-grupa');
            if (item.grupa_radova_id && grupa) {
                grupa.value = String(item.grupa_radova_id);
                tr.dataset.grupa = String(item.grupa_radova_id);
            }
            return loadVrste(tr, item.vrsta_radova_id || null)
                .then(function () { return loadPozicije(tr, item.pozicija_radova_id || null); })
                .then(function () { return loadPodpozicije(tr, item.podpozicija_radova_id || null); })
                .then(function () { markLinked(tr); applyFilters(); });
        }

        root.querySelectorAll('tr.js-kat-row').forEach(function (tr) {
            tr.querySelector('.js-grupa')?.addEventListener('change', function () {
                loadVrste(tr, null).then(function () { markLinked(tr); applyFilters(); });
            });
            tr.querySelector('.js-vrsta')?.addEventListener('change', function () {
                loadPozicije(tr, null).then(function () { markLinked(tr); applyFilters(); });
            });
            tr.querySelector('.js-pozicija')?.addEventListener('change', function () {
                loadPodpozicije(tr, null).then(function () { markLinked(tr); applyFilters(); });
            });
            tr.querySelector('.js-kat-accept')?.addEventListener('click', function () {
                applyKategorijaToRow(tr, {
                    grupa_radova_id: this.dataset.grupa || null,
                    vrsta_radova_id: this.dataset.vrsta || null,
                    pozicija_radova_id: this.dataset.pozicija || null,
                    podpozicija_radova_id: this.dataset.podpozicija || null,
                    label: this.dataset.label || '',
                }).then(function () {
                    const box = tr.querySelector('td:last-child');
                    if (box) {
                        box.innerHTML = '<div class="small text-success">Prihvaćeno</div>';
                    }
                });
            });
        });

        function initPredmerKategorijaSearch(input) {
            if (!input || input.dataset.kategorijaSearchBound === '1') return;
            input.dataset.kategorijaSearchBound = '1';
            const tr = input.closest('tr');
            const resultsEl = tr?.querySelector('.predmer-kategorija-results');
            if (!tr || !resultsEl) return;
            let timer = null;
            function hideResults() {
                resultsEl.innerHTML = '';
                resultsEl.style.display = 'none';
            }
            function showResults() {
                if (resultsEl.children.length) resultsEl.style.display = 'block';
            }
            resultsEl.addEventListener('mousedown', function (e) {
                const li = e.target.closest('li[data-kategorija-payload]');
                if (!li) return;
                e.preventDefault();
                try {
                    const item = JSON.parse(decodeURIComponent(li.dataset.kategorijaPayload));
                    applyKategorijaToRow(tr, item).then(function () {
                        input.value = item.label || '';
                        hideResults();
                    });
                } catch (err) {
                    console.error(err);
                }
            });
            input.addEventListener('input', function () {
                const q = this.value.trim();
                clearTimeout(timer);
                hideResults();
                if (q.length < 1) return;
                timer = setTimeout(function () {
                    fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    }).then(function (r) { return r.json(); }).then(function (data) {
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
                    }).catch(function (err) { console.error(err); });
                }, 250);
            });
        }
        root.querySelectorAll('.predmer-kategorija-search').forEach(initPredmerKategorijaSearch);

        const qEl = root.querySelector('.js-kat-filter-q');
        const gEl = root.querySelector('.js-kat-filter-grupa');
        const uEl = root.querySelector('.js-kat-filter-unlinked');
        const countEl = root.querySelector('.js-kat-filter-count');
        function applyFilters() {
            const q = (qEl?.value || '').trim().toLowerCase();
            const g = gEl?.value || '';
            const onlyUn = !!uEl?.checked;
            let shown = 0;
            root.querySelectorAll('tr.js-kat-row').forEach(function (tr) {
                const hay = ((tr.dataset.sifra || '') + ' ' + (tr.dataset.poz || '') + ' ' + (tr.dataset.opis || '')).toLowerCase();
                const okQ = q === '' || hay.indexOf(q) !== -1;
                const okG = g === '' || String(tr.querySelector('.js-grupa')?.value || tr.dataset.grupa || '') === g;
                const okU = !onlyUn || tr.dataset.linked !== '1';
                const show = okQ && okG && okU;
                tr.style.display = show ? '' : 'none';
                if (show) shown++;
            });
            if (countEl) countEl.textContent = shown + ' / ' + root.querySelectorAll('tr.js-kat-row').length + ' stavki';
        }
        qEl?.addEventListener('input', applyFilters);
        gEl?.addEventListener('change', applyFilters);
        uEl?.addEventListener('change', applyFilters);
        applyFilters();

        root.querySelector('form')?.addEventListener('submit', function () {
            root.querySelectorAll('.js-vrsta, .js-pozicija, .js-podpozicija').forEach(function (el) {
                if (el.disabled && el.value) el.disabled = false;
            });
        });

        document.addEventListener('mousedown', function (e) {
            if (e.target.closest('.predmer-kategorija-search') || e.target.closest('.predmer-kategorija-results')) {
                return;
            }
            root.querySelectorAll('.predmer-kategorija-results').forEach(function (el) {
                el.innerHTML = '';
                el.style.display = 'none';
            });
        });
    })(document.currentScript && document.currentScript.previousElementSibling);
</script>
