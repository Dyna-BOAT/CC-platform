@foreach($ponude as $ponuda)
@if(!empty($maskForeignOffers) && ! $ponuda->userCanManageDocuments(auth()->user()))
    @continue
@endif
@php
    $editTip = $ponuda->radimaterijal ? 'radimaterijal' : ($ponuda->materijal ? 'materijal' : 'rad');
    $editShowRadovi = in_array($editTip, ['rad', 'radimaterijal'], true);
    $editShowMaterijal = in_array($editTip, ['materijal', 'radimaterijal'], true);
    $editProjectId = $ponuda->project_id ?? ($project->id ?? '');
    $editGrupe = $ponuda->grupeRadova?->count()
        ? $ponuda->grupeRadova
        : collect($ponuda->grupaRadova ? [$ponuda->grupaRadova] : []);
@endphp
<div class="modal fade js-edit-ponuda-modal" id="editPonudaModal{{ $ponuda->id }}" tabindex="-1"
     aria-labelledby="editPonudaModalLabel{{ $ponuda->id }}" aria-hidden="true"
     data-ponuda-id="{{ $ponuda->id }}"
     data-project-id="{{ $editProjectId }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form action="{{ route('ponude.update', $ponuda->id) }}" method="POST" class="modal-content">
            @csrf
            @method('PUT')

            <div class="modal-header">
                <h5 class="modal-title" id="editPonudaModalLabel{{ $ponuda->id }}">Izmeni ponudu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <input type="hidden" name="user_id" value="{{ auth()->id() }}">
                    <div class="col-md-6">
                        <label for="poslovni_partner_id_{{ $ponuda->id }}" class="form-label">Poslovni partner</label>
                        <select name="poslovni_partner_id" id="poslovni_partner_id_{{ $ponuda->id }}" class="form-select" required>
                            @foreach($poslovniPartneri as $partner)
                            <option value="{{ $partner->id }}" @if($ponuda->poslovni_partner_id == $partner->id) selected @endif>{{ $partner->naziv }}</option>
                            @endforeach
                        </select>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="sync_dokumenti_partner" value="1" id="syncDokumentiPartner{{ $ponuda->id }}">
                            <label class="form-check-label small" for="syncDokumentiPartner{{ $ponuda->id }}">
                                Ispravi partnera i na svim dokumentima ove ponude
                            </label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="tip_angazovanja_{{ $ponuda->id }}" class="form-label">Tip angažovanja</label>
                        <select name="tip_angazovanja" id="tip_angazovanja_{{ $ponuda->id }}"
                                class="form-select js-edit-tip">
                            <option value="rad" @selected($editTip === 'rad')>Rad</option>
                            <option value="materijal" @selected($editTip === 'materijal')>Materijal</option>
                            <option value="radimaterijal" @selected($editTip === 'radimaterijal')>Rad i materijal</option>
                        </select>
                    </div>

                    {{-- Kategorije radova --}}
                    <div class="col-12 js-edit-radovi-block @if(! $editShowRadovi) d-none @endif">
                        <div class="border rounded p-3 bg-light">
                            <div class="fw-semibold mb-2">Kategorije radova</div>
                            <div class="mb-3 position-relative">
                                <label class="form-label small mb-1">Napredna pretraga kategorija</label>
                                <input type="text" class="form-control form-control-sm js-edit-kat-search"
                                       placeholder="Unesite šifru ili naziv (grupa, vrsta, pozicija)..." autocomplete="off">
                                <ul class="list-group position-absolute mt-1 w-100 js-edit-kat-results"
                                    style="z-index:1062; max-height:280px; overflow:auto;"></ul>
                                <div class="form-text">Izborom rezultata automatski se dodaju grupa, vrsta i pozicija ispod.</div>
                            </div>
                            <div class="mb-3 position-relative">
                                <label class="form-label small mb-1">Grupa radova</label>
                                <input type="text" class="form-control form-control-sm js-edit-grupa-search" placeholder="Pretraži grupu..." autocomplete="off">
                                <ul class="list-group position-absolute mt-1 w-100 js-edit-grupa-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-edit-selected-grupe">
                                    @foreach($editGrupe as $g)
                                        @if($g)
                                        <span class="badge bg-secondary d-inline-flex align-items-center gap-1 js-edit-tag"
                                              data-kind="grupa" data-id="{{ $g->id }}">
                                            {{ trim(($g->sifra ? $g->sifra.' - ' : '').($g->naziv ?? '')) }}
                                            <button type="button" class="btn-close btn-close-white btn-sm" aria-label="Ukloni"></button>
                                            <input type="hidden" name="grupe_radova_id[]" value="{{ $g->id }}">
                                        </span>
                                        @endif
                                    @endforeach
                                </div>
                                @if($editGrupe->first())
                                    <input type="hidden" name="grupa_radova_id" class="js-edit-primary-grupa" value="{{ $editGrupe->first()->id }}">
                                @else
                                    <input type="hidden" name="grupa_radova_id" class="js-edit-primary-grupa" value="">
                                @endif
                            </div>
                            <div class="mb-3 position-relative">
                                <label class="form-label small mb-1">Vrsta radova</label>
                                <input type="text" class="form-control form-control-sm js-edit-vrsta-search" placeholder="Pretraži vrstu..." autocomplete="off"
                                       @disabled($editGrupe->isEmpty())>
                                <ul class="list-group position-absolute mt-1 w-100 js-edit-vrsta-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-edit-selected-vrste">
                                    @foreach($ponuda->vrstaRadova ?? [] as $v)
                                        <span class="badge bg-success d-inline-flex align-items-center gap-1 js-edit-tag"
                                              data-kind="vrsta" data-id="{{ $v->id }}" data-grupa-id="{{ $v->grupa_radova_id ?? '' }}">
                                            {{ trim(($v->sifra ? $v->sifra.' - ' : '').($v->naziv ?? '')) }}
                                            <button type="button" class="btn-close btn-close-white btn-sm" aria-label="Ukloni"></button>
                                            <input type="hidden" name="vrste_radova_id[]" value="{{ $v->id }}">
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                            <div class="position-relative">
                                <label class="form-label small mb-1">Pozicija radova</label>
                                <input type="text" class="form-control form-control-sm js-edit-pozicija-search" placeholder="Pretraži poziciju..." autocomplete="off"
                                       @disabled(!($ponuda->vrstaRadova?->count()))>
                                <ul class="list-group position-absolute mt-1 w-100 js-edit-pozicija-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-edit-selected-pozicije">
                                    @foreach($ponuda->pozicijaRadova ?? [] as $p)
                                        <span class="badge bg-warning text-dark d-inline-flex align-items-center gap-1 js-edit-tag"
                                              data-kind="pozicija" data-id="{{ $p->id }}" data-vrsta-id="{{ $p->vrsta_radova_id ?? '' }}">
                                            {{ trim(($p->sifra ? $p->sifra.' - ' : '').($p->naziv ?? '')) }}
                                            <button type="button" class="btn-close btn-sm" aria-label="Ukloni"></button>
                                            <input type="hidden" name="pozicije_radova_id[]" value="{{ $p->id }}">
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Materijali --}}
                    <div class="col-12 js-edit-materijali-block @if(! $editShowMaterijal) d-none @endif">
                        <div class="border rounded p-3 bg-light">
                            <div class="fw-semibold mb-2">Materijal</div>
                            <div class="position-relative">
                                <label class="form-label small mb-1">Materijal (pretraga po nazivu)</label>
                                <input type="text" class="form-control form-control-sm js-edit-materijal-search" placeholder="Unesite naziv..." autocomplete="off">
                                <ul class="list-group position-absolute mt-1 w-100 js-edit-materijal-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="form-text">Enter dodaje slobodan naziv.</div>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-edit-selected-materijali">
                                    @foreach($ponuda->materijali ?? [] as $mat)
                                        <span class="badge bg-info text-dark d-inline-flex align-items-center gap-1 js-edit-tag"
                                              data-kind="materijal" data-naziv="{{ $mat->naziv }}" data-plan-id="{{ $mat->plan_nabavka_id ?? '' }}">
                                            {{ $mat->naziv }}
                                            <button type="button" class="btn-close btn-sm" aria-label="Ukloni"></button>
                                            <input type="hidden" name="materijali_nazivi[]" value="{{ $mat->naziv }}">
                                            <input type="hidden" name="materijali_plan_nabavka_id[]" value="{{ $mat->plan_nabavka_id ?? '' }}">
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="datum_slanja_ponude_{{ $ponuda->id }}" class="form-label">Datum slanja upita</label>
                        @php
                            $ds = $ponuda->getAttributes()['datum_slanja_ponude'] ?? null;
                            $dsVal = '';
                            if (is_string($ds) && $ds !== '') {
                                $dsVal = substr($ds, 0, 10);
                                // ako je dd.mm.yyyy ili sličan lokalni format
                                if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})/', $ds, $m)) {
                                    $dsVal = $m[3] . '-' . $m[2] . '-' . $m[1];
                                }
                            } elseif ($ponuda->created_at) {
                                $dsVal = $ponuda->created_at->format('Y-m-d');
                            }
                        @endphp
                        <input type="date" name="datum_slanja_ponude" id="datum_slanja_ponude_{{ $ponuda->id }}" class="form-control" value="{{ $dsVal }}">
                    </div>

                    <div class="col-md-6">
                        <label for="datum_ponude_{{ $ponuda->id }}" class="form-label">Datum ponude (pristizanje)</label>
                        <input type="date" name="datum_ponude" id="datum_ponude_{{ $ponuda->id }}" class="form-control"
                               value="{{ optional($ponuda->datum_ponude)->format('Y-m-d') }}">
                        <small class="text-muted">Nije obavezno.</small>
                    </div>

                    <div class="col-md-6">
                        <label for="vrednost_radova_{{ $ponuda->id }}" class="form-label">Vrednost radova</label>
                        <input type="text" inputmode="decimal" name="vrednost_radova" id="vrednost_radova_{{ $ponuda->id }}" class="form-control"
                               value="{{ $ponuda->vrednost_radova !== null ? number_format((float) $ponuda->vrednost_radova, 2, ',', '.') : '' }}"
                               placeholder="npr. 1.500.000,00">
                    </div>

                    <div class="col-md-6">
                        <label for="valuta_placanja_{{ $ponuda->id }}" class="form-label">Valuta</label>
                        <select name="valuta_placanja" id="valuta_placanja_{{ $ponuda->id }}" class="form-select">
                            <option value="EUR" @selected(($ponuda->valuta_placanja ?? 'EUR') === 'EUR')>EUR</option>
                            <option value="RSD" @selected(($ponuda->valuta_placanja ?? '') === 'RSD')>RSD</option>
                            <option value="USD" @selected(($ponuda->valuta_placanja ?? '') === 'USD')>USD</option>
                        </select>
                    </div>

                    <div class="col-6">
                        <label for="razlog_odbijanja_{{ $ponuda->id }}" class="form-label">Razlog odbijanja</label>
                        <textarea name="razlog_odbijanja" id="razlog_odbijanja_{{ $ponuda->id }}" class="form-control" rows="2">{{ $ponuda->razlog_odbijanja }}</textarea>
                    </div>
                    <div class="col-6">
                        <label for="dinamika_placanja_{{ $ponuda->id }}" class="form-label">Dinamika plaćanja / komentar</label>
                        <textarea name="dinamika_placanja" id="dinamika_placanja_{{ $ponuda->id }}" class="form-control" rows="2">{{ $ponuda->dinamika_placanja ?? '' }}</textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj promene</button>
            </div>
        </form>
    </div>
</div>
@endforeach

<script>
document.addEventListener('DOMContentLoaded', function () {
    const materijalSearchUrl = @json(route('ajax.search-materijal'));

    function syncTipBlocks(modal) {
        const tip = modal.querySelector('.js-edit-tip')?.value || 'rad';
        const radovi = modal.querySelector('.js-edit-radovi-block');
        const materijali = modal.querySelector('.js-edit-materijali-block');
        if (radovi) radovi.classList.toggle('d-none', !(tip === 'rad' || tip === 'radimaterijal'));
        if (materijali) materijali.classList.toggle('d-none', !(tip === 'materijal' || tip === 'radimaterijal'));
    }

    function refreshPrimaryGrupa(modal) {
        const primary = modal.querySelector('.js-edit-primary-grupa');
        const first = modal.querySelector('.js-edit-selected-grupe input[name="grupe_radova_id[]"]');
        if (primary) primary.value = first ? first.value : '';
        const vrstaSearch = modal.querySelector('.js-edit-vrsta-search');
        const pozSearch = modal.querySelector('.js-edit-pozicija-search');
        const hasGrupa = !!first;
        const hasVrsta = !!modal.querySelector('.js-edit-selected-vrste input[name="vrste_radova_id[]"]');
        if (vrstaSearch) vrstaSearch.disabled = !hasGrupa;
        if (pozSearch) pozSearch.disabled = !hasVrsta;
    }

    function makeTag(opts) {
        const span = document.createElement('span');
        const isWarning = opts.kind === 'pozicija';
        const isInfo = opts.kind === 'materijal';
        const isSuccess = opts.kind === 'vrsta';
        span.className = 'badge ' + (isInfo ? 'bg-info text-dark' : isWarning ? 'bg-warning text-dark' : isSuccess ? 'bg-success' : 'bg-secondary')
            + ' d-inline-flex align-items-center gap-1 js-edit-tag';
        span.dataset.kind = opts.kind;
        if (opts.id) span.dataset.id = opts.id;
        if (opts.naziv) span.dataset.naziv = opts.naziv;
        if (opts.planId != null) span.dataset.planId = opts.planId || '';
        if (opts.grupaId) span.dataset.grupaId = opts.grupaId;
        if (opts.vrstaId) span.dataset.vrstaId = opts.vrstaId;

        span.appendChild(document.createTextNode(opts.label + ' '));
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = (isWarning || isInfo) ? 'btn-close btn-sm' : 'btn-close btn-close-white btn-sm';
        btn.setAttribute('aria-label', 'Ukloni');
        span.appendChild(btn);

        (opts.hiddens || []).forEach(function (h) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = h.name;
            input.value = h.value;
            span.appendChild(input);
        });
        return span;
    }

    function clearResults(ul) {
        if (ul) ul.innerHTML = '';
    }

    document.querySelectorAll('.js-edit-ponuda-modal').forEach(function (modal) {
        modal.querySelector('.js-edit-tip')?.addEventListener('change', function () {
            syncTipBlocks(modal);
        });

        modal.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-edit-tag .btn-close');
            if (!btn) return;
            const tag = btn.closest('.js-edit-tag');
            if (!tag) return;
            const kind = tag.dataset.kind;
            const id = tag.dataset.id;
            tag.remove();
            if (kind === 'grupa' && id) {
                modal.querySelectorAll('.js-edit-selected-vrste .js-edit-tag').forEach(function (vTag) {
                    if (vTag.dataset.grupaId && String(vTag.dataset.grupaId) === String(id)) {
                        vTag.remove();
                    }
                });
            }
            if (kind === 'grupa' || kind === 'vrsta') {
                if (!modal.querySelector('.js-edit-selected-vrste .js-edit-tag')) {
                    modal.querySelectorAll('.js-edit-selected-pozicije .js-edit-tag').forEach(function (p) { p.remove(); });
                }
            }
            refreshPrimaryGrupa(modal);
        });

        // Napredna pretraga kategorija (kao na formi dinamike izvođenja)
        function addKatTag(kind, boxSelector, hiddenName, id, label, extraData) {
            const box = modal.querySelector(boxSelector);
            if (!box || !id) return;
            if (box.querySelector('input[name="' + hiddenName + '"][value="' + id + '"]')) return;
            box.appendChild(makeTag(Object.assign({
                kind: kind,
                id: String(id),
                label: label,
                hiddens: [{ name: hiddenName, value: id }],
            }, extraData || {})));
        }

        function applyKategorijaSelection(item) {
            const parts = String(item.label || '').split(' › ').map(s => s.trim());
            if (item.grupa_radova_id) {
                addKatTag('grupa', '.js-edit-selected-grupe', 'grupe_radova_id[]',
                    item.grupa_radova_id, parts[0] || 'Grupa');
            }
            if (item.vrsta_radova_id) {
                addKatTag('vrsta', '.js-edit-selected-vrste', 'vrste_radova_id[]',
                    item.vrsta_radova_id, parts[1] || parts[0] || 'Vrsta',
                    { grupaId: item.grupa_radova_id ? String(item.grupa_radova_id) : '' });
            }
            if (item.pozicija_radova_id) {
                addKatTag('pozicija', '.js-edit-selected-pozicije', 'pozicije_radova_id[]',
                    item.pozicija_radova_id, parts[2] || parts[parts.length - 1] || 'Pozicija',
                    { vrstaId: item.vrsta_radova_id ? String(item.vrsta_radova_id) : '' });
            }
            refreshPrimaryGrupa(modal);
        }

        let tKat = null;
        const katSearch = modal.querySelector('.js-edit-kat-search');
        katSearch?.addEventListener('input', function () {
            const q = this.value.trim();
            const results = modal.querySelector('.js-edit-kat-results');
            clearTimeout(tKat);
            clearResults(results);
            if (q.length < 2) return;
            tKat = setTimeout(function () {
                fetch('{{ route('ajax.search-kategorije') }}?q=' + encodeURIComponent(q), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(r => r.ok ? r.json() : [])
                    .then(function (data) {
                        clearResults(results);
                        if (!data || !data.length) {
                            results.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata</li>';
                            return;
                        }
                        data.forEach(function (item) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1';
                            const badge = item.type === 'grupa' ? 'Grupa'
                                : item.type === 'vrsta' ? 'Vrsta'
                                : item.type === 'pozicija' ? 'Pozicija'
                                : 'Podpozicija';
                            li.innerHTML = '<span class="badge bg-light text-dark border me-1">' + badge + '</span>';
                            li.appendChild(document.createTextNode(item.label || ''));
                            li.addEventListener('mousedown', function (e) {
                                e.preventDefault();
                                applyKategorijaSelection(item);
                                katSearch.value = '';
                                clearResults(results);
                            });
                            results.appendChild(li);
                        });
                    });
            }, 250);
        });
        katSearch?.addEventListener('blur', function () {
            setTimeout(() => clearResults(modal.querySelector('.js-edit-kat-results')), 200);
        });

        // Grupa search
        let tGrupa = null;
        modal.querySelector('.js-edit-grupa-search')?.addEventListener('input', function () {
            const q = this.value.trim();
            const results = modal.querySelector('.js-edit-grupa-results');
            clearTimeout(tGrupa);
            clearResults(results);
            if (q.length < 1) return;
            tGrupa = setTimeout(function () {
                fetch('/ajax/search-grupa?q=' + encodeURIComponent(q))
                    .then(r => r.json())
                    .then(function (data) {
                        clearResults(results);
                        (data || []).forEach(function (g) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1';
                            li.textContent = (g.sifra ? g.sifra + ' - ' : '') + (g.naziv || '');
                            li.addEventListener('click', function () {
                                const box = modal.querySelector('.js-edit-selected-grupe');
                                if (box.querySelector('input[name="grupe_radova_id[]"][value="' + g.id + '"]')) return;
                                box.appendChild(makeTag({
                                    kind: 'grupa',
                                    id: String(g.id),
                                    label: li.textContent,
                                    hiddens: [{ name: 'grupe_radova_id[]', value: g.id }],
                                }));
                                modal.querySelector('.js-edit-grupa-search').value = '';
                                clearResults(results);
                                refreshPrimaryGrupa(modal);
                            });
                            results.appendChild(li);
                        });
                    });
            }, 250);
        });

        // Vrsta search
        let tVrsta = null;
        modal.querySelector('.js-edit-vrsta-search')?.addEventListener('input', function () {
            const q = this.value.trim();
            const results = modal.querySelector('.js-edit-vrsta-results');
            clearTimeout(tVrsta);
            clearResults(results);
            const grupaIds = Array.from(modal.querySelectorAll('.js-edit-selected-grupe input[name="grupe_radova_id[]"]')).map(i => i.value);
            if (!grupaIds.length || q.length < 1) return;
            tVrsta = setTimeout(function () {
                Promise.all(grupaIds.map(function (gid) {
                    return fetch('/ajax/vrste-radova/' + encodeURIComponent(gid) + '?q=' + encodeURIComponent(q))
                        .then(r => r.ok ? r.json() : [])
                        .catch(() => []);
                })).then(function (chunks) {
                    clearResults(results);
                    const seen = new Set();
                    chunks.flat().forEach(function (v) {
                        if (!v || !v.id || seen.has(v.id)) return;
                        seen.add(v.id);
                        const label = (v.sifra ? v.sifra + ' - ' : '') + (v.naziv || '');
                        if (q && !label.toLowerCase().includes(q.toLowerCase())) return;
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action py-1';
                        li.textContent = label;
                        li.addEventListener('click', function () {
                            const box = modal.querySelector('.js-edit-selected-vrste');
                            if (box.querySelector('input[name="vrste_radova_id[]"][value="' + v.id + '"]')) return;
                            box.appendChild(makeTag({
                                kind: 'vrsta',
                                id: String(v.id),
                                grupaId: v.grupa_radova_id ? String(v.grupa_radova_id) : '',
                                label: label,
                                hiddens: [{ name: 'vrste_radova_id[]', value: v.id }],
                            }));
                            modal.querySelector('.js-edit-vrsta-search').value = '';
                            clearResults(results);
                            refreshPrimaryGrupa(modal);
                        });
                        results.appendChild(li);
                    });
                });
            }, 250);
        });

        // Pozicija search
        let tPoz = null;
        modal.querySelector('.js-edit-pozicija-search')?.addEventListener('input', function () {
            const q = this.value.trim();
            const results = modal.querySelector('.js-edit-pozicija-results');
            clearTimeout(tPoz);
            clearResults(results);
            const vrstaIds = Array.from(modal.querySelectorAll('.js-edit-selected-vrste input[name="vrste_radova_id[]"]')).map(i => i.value);
            if (!vrstaIds.length || q.length < 1) return;
            tPoz = setTimeout(function () {
                Promise.all(vrstaIds.map(function (vid) {
                    return fetch('/ajax/pozicije-radova/' + encodeURIComponent(vid))
                        .then(r => r.ok ? r.json() : [])
                        .catch(() => []);
                })).then(function (chunks) {
                    clearResults(results);
                    const seen = new Set();
                    chunks.flat().forEach(function (p) {
                        if (!p || !p.id || seen.has(p.id)) return;
                        seen.add(p.id);
                        const label = (p.sifra ? p.sifra + ' - ' : '') + (p.naziv || '');
                        if (q && !label.toLowerCase().includes(q.toLowerCase())) return;
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action py-1';
                        li.textContent = label;
                        li.addEventListener('click', function () {
                            const box = modal.querySelector('.js-edit-selected-pozicije');
                            if (box.querySelector('input[name="pozicije_radova_id[]"][value="' + p.id + '"]')) return;
                            box.appendChild(makeTag({
                                kind: 'pozicija',
                                id: String(p.id),
                                vrstaId: p.vrsta_radova_id ? String(p.vrsta_radova_id) : '',
                                label: label,
                                hiddens: [{ name: 'pozicije_radova_id[]', value: p.id }],
                            }));
                            modal.querySelector('.js-edit-pozicija-search').value = '';
                            clearResults(results);
                        });
                        results.appendChild(li);
                    });
                });
            }, 250);
        });

        // Materijal search
        let tMat = null;
        const matSearch = modal.querySelector('.js-edit-materijal-search');
        matSearch?.addEventListener('input', function () {
            const q = this.value.trim();
            const results = modal.querySelector('.js-edit-materijal-results');
            clearTimeout(tMat);
            clearResults(results);
            if (q.length < 1) return;
            const projectId = modal.dataset.projectId || '';
            tMat = setTimeout(function () {
                const url = materijalSearchUrl + '?q=' + encodeURIComponent(q)
                    + (projectId ? '&project_id=' + encodeURIComponent(projectId) : '');
                fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(function (data) {
                        clearResults(results);
                        (data || []).forEach(function (item) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1';
                            li.textContent = item.label || item.naziv;
                            li.addEventListener('click', function () {
                                addMaterijal(modal, item);
                                matSearch.value = '';
                                clearResults(results);
                            });
                            results.appendChild(li);
                        });
                        if (!data?.length) {
                            results.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata — Enter za slobodan unos</li>';
                        }
                    });
            }, 250);
        });
        matSearch?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const q = this.value.trim();
                if (q) {
                    addMaterijal(modal, { naziv: q, plan_nabavka_id: null });
                    this.value = '';
                    clearResults(modal.querySelector('.js-edit-materijal-results'));
                }
            }
        });

        refreshPrimaryGrupa(modal);
        syncTipBlocks(modal);
    });

    function addMaterijal(modal, item) {
        const naziv = (item.naziv || '').trim();
        if (!naziv) return;
        const box = modal.querySelector('.js-edit-selected-materijali');
        const exists = Array.from(box.querySelectorAll('.js-edit-tag')).some(function (t) {
            return (t.dataset.naziv || '').toLowerCase() === naziv.toLowerCase();
        });
        if (exists) return;
        box.appendChild(makeTag({
            kind: 'materijal',
            naziv: naziv,
            planId: item.plan_nabavka_id || '',
            label: naziv,
            hiddens: [
                { name: 'materijali_nazivi[]', value: naziv },
                { name: 'materijali_plan_nabavka_id[]', value: item.plan_nabavka_id || '' },
            ],
        }));
    }
});
</script>
