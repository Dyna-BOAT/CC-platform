@php
    $prefix = $idPrefix ?? 'Global';
    $formRouteName = $formRouteName ?? 'upit-ponuda.global';
    $clearParams = $formClearParams ?? array_filter(!empty($tender) ? ['tender' => $tender->id] : (!empty($project) ? ['project' => $project->id] : []));
    $showAllParams = $formShowAllParams ?? array_filter(array_merge($clearParams, ['pretraga' => 1]));
@endphp

<div class="card mb-4 border-secondary shadow-sm">
    <div class="card-header bg-secondary text-white py-2">
        <h5 class="mb-0 h6"><i class="bi bi-search"></i> Pretraga svih upita i ponuda</h5>
        <div class="small fw-normal opacity-75">Objedinjena lista po svim tenderima / projektima</div>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route($formRouteName) }}" class="d-flex gap-2 align-items-center mb-3 flex-wrap">
            <input type="hidden" name="pretraga" value="1">
            @if(!empty($project))
                <input type="hidden" name="project" value="{{ $project->id }}">
            @endif
            @if(!empty($tender))
                <input type="hidden" name="tender" value="{{ $tender->id }}">
            @endif

            @if(!empty($tenders) && $tenders->count())
                <select name="filter_tender_id" class="form-select form-select-sm" style="min-width: 200px;" title="Sužavanje pretrage po tenderu">
                    <option value="">Svi tenderi (pretraga)</option>
                    @foreach($tenders as $t)
                        <option value="{{ $t->id }}" @selected((string) request('filter_tender_id', request('tender')) === (string) $t->id)>
                            {{ $t->name }}
                        </option>
                    @endforeach
                </select>
            @endif

            @if(!empty($projects) && $projects->count())
                <select name="filter_project_id" class="form-select form-select-sm" style="min-width: 200px;" title="Opciono sužavanje pretrage — podrazumevano prati izabrani projekat gore">
                    <option value="">Svi projekti (pretraga)</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" @selected((string) request('filter_project_id', request('project')) === (string) $p->id)>
                            {{ $p->name }}
                        </option>
                    @endforeach
                </select>
            @endif

            <div class="position-relative">
                <input type="text" name="partner" class="form-control form-control-sm ponudjacSearch{{ $prefix }}" placeholder="Kooperant" value="{{ request('partner') }}" autocomplete="off">
            </div>
            <div class="position-relative">
                <input type="text" id="grupaRadovaSearch{{ $prefix }}" class="form-control form-control-sm" placeholder="Grupa radova" autocomplete="off" value="{{ request('grupa') }}">
                <ul id="grupaRadovaResults{{ $prefix }}" class="list-group position-absolute mt-1 w-100"></ul>
                <input type="hidden" name="grupa_radova_id" id="grupaRadovaId{{ $prefix }}" value="{{ request('grupa_radova_id') }}">
            </div>
            <div class="position-relative">
                <input type="text" id="vrstaRadovaSearch{{ $prefix }}" class="form-control form-control-sm" placeholder="Vrsta radova" autocomplete="off" value="{{ request('vrsta') }}" @disabled(!request('grupa_radova_id'))>
                <ul id="vrstaRadovaResults{{ $prefix }}" class="list-group position-absolute mt-1 w-100"></ul>
                <input type="hidden" name="vrsta_radova_id" id="vrstaRadovaId{{ $prefix }}" value="{{ request('vrsta_radova_id') }}">
            </div>
            <div class="position-relative">
                <input type="text" id="pozicijaRadovaSearch{{ $prefix }}" class="form-control form-control-sm" placeholder="Pozicija radova" autocomplete="off" value="{{ request('pozicija') }}" @disabled(!request('vrsta_radova_id'))>
                <ul id="pozicijaRadovaResults{{ $prefix }}" class="list-group position-absolute mt-1 w-100"></ul>
                <input type="hidden" name="pozicija_radova_id" id="pozicijaRadovaId{{ $prefix }}" value="{{ request('pozicija_radova_id') }}">
            </div>
            <select name="status" class="form-select form-select-sm">
                <option value="">Svi statusi</option>
                <option value="prihvacen" @selected(request('status') == 'prihvacen')>Prihvaćen</option>
                <option value="odbijen" @selected(request('status') == 'odbijen')>Odbijen</option>
            </select>
            <select name="filter_type" class="form-select form-select-sm">
                <option value="">Sve vrste</option>
                <option value="materijal" @selected(request('filter_type') == 'materijal')>Materijal</option>
                <option value="radimaterijal" @selected(request('filter_type') == 'radimaterijal')>Rad i Materijal</option>
                <option value="rad" @selected(request('filter_type') == 'rad')>Rad/Usluge</option>
            </select>
            @if(!empty($posiljaociPretraga) && $posiljaociPretraga->count())
                <select name="user_id" class="form-select form-select-sm" title="Ko je poslao upit">
                    <option value="">Svi pošiljaoci</option>
                    @foreach($posiljaociPretraga as $u)
                        <option value="{{ $u->id }}" @selected((string) request('user_id') === (string) $u->id)>
                            {{ $u->name }}
                        </option>
                    @endforeach
                </select>
            @endif
            <input type="date" name="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
            <input type="date" name="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
            <button type="submit" class="btn btn-sm btn-outline-dark">Filtriraj</button>
            <a href="{{ route($formRouteName, $showAllParams) }}" class="btn btn-sm btn-outline-primary">Prikaži sve</a>
            <a href="{{ route($formRouteName, $clearParams) }}" class="btn btn-sm btn-outline-secondary">Očisti</a>
        </form>

        @if($ponudePretraga === null)
            <p class="text-muted small mb-0">Postavite filtere i kliknite <strong>Filtriraj</strong> za pregled svih upita i ponuda.</p>
        @elseif($ponudePretraga->isEmpty())
            <div class="alert alert-info mb-0 py-2 small">Nema rezultata za zadate kriterijume.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-striped table-bordered align-middle mb-2">
                    <thead class="table-dark">
                        <tr>
                            <th>Projekat</th>
                            <th>Tender</th>
                            <th>Ponuđač</th>
                            <th>Datum</th>
                            <th>Poslao</th>
                            <th>Status ponude</th>
                            <th>Email</th>
                            <th>Kategorija</th>
                            <th>Dokumenti</th>
                            <th>Odgovori</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ponudePretraga as $ponuda)
                            <tr>
                                <td class="small">{{ $ponuda->project?->name ?? '—' }}</td>
                                <td class="small">{{ $ponuda->tender?->name ?? '—' }}</td>
                                <td class="small">{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->naziv_ponudjaca ?? '—' }}</td>
                                <td class="small text-nowrap">{{ optional($ponuda->created_at)->format('d.m.Y H:i') ?? '—' }}</td>
                                <td class="small">{{ $ponuda->user?->name ?? '—' }}</td>
                                <td class="small">
                                    @if($ponuda->finalna == 'yes')
                                        <span class="badge bg-success">Prihvaćen</span>
                                    @elseif($ponuda->ponuda_odbijena == 'da')
                                        <span class="badge bg-danger">Odbijen</span>
                                    @else
                                        <span class="badge bg-secondary">N/A</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @include('ponuda.partials.email-delivery-cell', ['ponuda' => $ponuda])
                                </td>
                                <td class="small">
                                    @if($ponuda->materijali?->count())
                                        @foreach($ponuda->materijali->take(3) as $mat)
                                            <span class="badge bg-info text-dark">{{ $mat->naziv }}</span>
                                        @endforeach
                                    @elseif($ponuda->grupeRadova?->count())
                                        @foreach($ponuda->grupeRadova->take(2) as $grupa)
                                            <span class="badge bg-secondary">{{ $grupa->sifra }} {{ $grupa->naziv }}</span>
                                        @endforeach
                                    @elseif($ponuda->grupaRadova)
                                        <span class="badge bg-secondary">{{ $ponuda->grupaRadova->sifra }} {{ $ponuda->grupaRadova->naziv }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="small">
                                    @if($ponuda->documents?->count())
                                        {{ $ponuda->documents->count() }} fajl(a)
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="small text-nowrap">
                                    @include('ponuda.partials.gmail-replies-button', ['ponuda' => $ponuda])
                                </td>
                                <td class="small text-nowrap">
                                    @if($ponuda->tender_id)
                                        <a href="{{ route('lista-upita-ponuda', $ponuda->tender_id) }}" class="btn btn-outline-dark btn-sm py-0">Na tenderu</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {!! $ponudePretraga->links('pagination.custom') !!}
            @include('ponuda.partials.email-delivery-modal')
            @once
                @include('ponuda.partials.gmail-replies-modal')
                @include('ponuda.partials.manual-reply-modal')
            @endonce
        @endif
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const prefix = @json($prefix);

    // Partner autocomplete
    const ponudjacInput = document.querySelector('.ponudjacSearch' + prefix);
    if (ponudjacInput) {
        ponudjacInput.addEventListener('input', function() {
            const term = this.value;
            const input = this;
            if (term.length < 1) { removeDropdown(input); return; }
            fetch(@json(route('partners.search')) + '?q=' + encodeURIComponent(term))
                .then(r => r.json())
                .then(data => {
                    removeDropdown(input);
                    const dd = document.createElement('div');
                    dd.className = 'autocomplete-dropdown';
                    dd.style.cssText = 'position:absolute;z-index:9999;background:#fff;border:1px solid #ccc;max-height:200px;overflow:auto;width:100%;';
                    data.forEach(item => {
                        const opt = document.createElement('div');
                        opt.style.cssText = 'padding:6px 10px;cursor:pointer;';
                        opt.textContent = item.naziv + (item.pib ? ` (${window.partnerPoreznaOznaka(item)}: ${item.pib})` : '');
                        opt.addEventListener('click', () => { input.value = item.naziv; removeDropdown(input); });
                        dd.appendChild(opt);
                    });
                    input.parentElement.style.position = 'relative';
                    input.parentElement.appendChild(dd);
                });
        });
    }

    function removeDropdown(el) {
        el.parentElement.querySelector('.autocomplete-dropdown')?.remove();
    }

    document.addEventListener('click', e => {
        if (!e.target.closest('.ponudjacSearch' + prefix)) {
            document.querySelectorAll('.autocomplete-dropdown').forEach(d => d.remove());
        }
    });

    const grupaInput = document.getElementById('grupaRadovaSearch' + prefix);
    const grupaResults = document.getElementById('grupaRadovaResults' + prefix);
    const grupaHidden = document.getElementById('grupaRadovaId' + prefix);
    const vrstaInput = document.getElementById('vrstaRadovaSearch' + prefix);
    const vrstaResults = document.getElementById('vrstaRadovaResults' + prefix);
    const vrstaHidden = document.getElementById('vrstaRadovaId' + prefix);
    const pozInput = document.getElementById('pozicijaRadovaSearch' + prefix);
    const pozResults = document.getElementById('pozicijaRadovaResults' + prefix);
    const pozHidden = document.getElementById('pozicijaRadovaId' + prefix);

    if (!grupaInput) return;

    let grupaTimeout, vrstaTimeout, pozTimeout;

    function clearDependent() {
        if (!vrstaInput || !pozInput) return;
        vrstaInput.value = '';
        vrstaHidden.value = '';
        vrstaResults.innerHTML = '';
        vrstaInput.disabled = true;
        pozInput.value = '';
        pozHidden.value = '';
        pozResults.innerHTML = '';
        pozInput.disabled = true;
    }

    grupaInput.addEventListener('input', function() {
        const q = this.value.trim();
        grupaHidden.value = '';
        clearDependent();
        clearTimeout(grupaTimeout);
        grupaResults.innerHTML = '';
        if (q.length < 1) return;
        grupaTimeout = setTimeout(() => {
            fetch('/ajax/search-grupa?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    grupaResults.innerHTML = '';
                    (data || []).forEach(g => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (g.sifra ? g.sifra + ' - ' : '') + g.naziv;
                        li.addEventListener('click', () => {
                            grupaInput.value = li.textContent;
                            grupaHidden.value = String(g.id);
                            grupaResults.innerHTML = '';
                            vrstaInput.disabled = false;
                        });
                        grupaResults.appendChild(li);
                    });
                });
        }, 250);
    });

    vrstaInput?.addEventListener('input', function() {
        const q = this.value.trim();
        vrstaHidden.value = '';
        pozInput.value = '';
        pozHidden.value = '';
        pozResults.innerHTML = '';
        pozInput.disabled = true;
        clearTimeout(vrstaTimeout);
        vrstaResults.innerHTML = '';
        if (!grupaHidden.value || q.length < 1) return;
        vrstaTimeout = setTimeout(() => {
            fetch('/ajax/vrste-radova/' + encodeURIComponent(grupaHidden.value) + '?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    vrstaResults.innerHTML = '';
                    (data || []).forEach(v => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (v.sifra ? v.sifra + ' - ' : '') + v.naziv;
                        li.addEventListener('click', () => {
                            vrstaInput.value = li.textContent;
                            vrstaHidden.value = String(v.id);
                            vrstaResults.innerHTML = '';
                            pozInput.disabled = false;
                        });
                        vrstaResults.appendChild(li);
                    });
                });
        }, 250);
    });

    pozInput?.addEventListener('input', function() {
        const q = this.value.trim();
        pozHidden.value = '';
        clearTimeout(pozTimeout);
        pozResults.innerHTML = '';
        if (!vrstaHidden.value || q.length < 1) return;
        pozTimeout = setTimeout(() => {
            fetch('/ajax/pozicije-radova/' + encodeURIComponent(vrstaHidden.value) + '?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    pozResults.innerHTML = '';
                    (data || []).forEach(p => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (p.sifra ? p.sifra + ' - ' : '') + p.naziv;
                        li.addEventListener('click', () => {
                            pozInput.value = li.textContent;
                            pozHidden.value = String(p.id);
                            pozResults.innerHTML = '';
                        });
                        pozResults.appendChild(li);
                    });
                });
        }, 250);
    });
});
</script>
@endpush
