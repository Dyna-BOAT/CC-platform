@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $vrsteByGrupa = $vrste->groupBy('grupa_radova_id');
    $pozicijeByVrsta = $pozicije->groupBy('vrsta_radova_id');
    $podpozicijeByPozicija = $podpozicije->groupBy('pozicija_radova_id');
    $canManage = auth()->user()->hasRole(['admin', 'superadmin']);
@endphp
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="mb-0">Kategorije Radova</h2>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('kategorije.spisak') }}" class="btn btn-sm btn-outline-secondary">Spisak (samo pregled)</a>
            <a href="{{ route('kategorije.export') }}" class="btn btn-sm btn-outline-secondary">Export</a>
        </div>
    </div>

    <!-- Create Forms (collapsed by default) -->
    <div class="card mb-4">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center"
             role="button" data-bs-toggle="collapse" data-bs-target="#katCreatePanel" aria-expanded="false">
            <h5 class="mb-0">➕ Dodaj nove kategorije</h5>
            <span class="small">klikni da otvoriš / zatvoriš</span>
        </div>
        <div id="katCreatePanel" class="collapse">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <h6 class="border-bottom pb-2">Nova Grupa</h6>
                        <form method="POST" action="{{ route('kategorije.grupa.store') }}">
                            @csrf
                            <input id="grupaSifra" type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
                            <input type="text" name="naziv" class="form-control form-control-sm mb-2" placeholder="Naziv" required>
                            <textarea name="opis" class="form-control form-control-sm mb-2" placeholder="Opis (opciono)" rows="2"></textarea>
                            <button class="btn btn-success btn-sm w-100">Dodaj grupu</button>
                        </form>
                    </div>

                    <div class="col-md-3 mb-3">
                        <h6 class="border-bottom pb-2">Nova Vrsta</h6>
                        <form method="POST" action="{{ route('kategorije.vrsta.store') }}">
                            @csrf
                            <select name="grupa_radova_id" id="grupaSelectVrsta" class="form-select form-select-sm mb-2" required>
                                <option value="">Izaberi grupu</option>
                                @foreach($grupe as $g)
                                    <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                                @endforeach
                            </select>
                            <input id="vrstaSifra" type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
                            <input type="text" name="naziv" class="form-control form-control-sm mb-2" placeholder="Naziv" required>
                            <button class="btn btn-success btn-sm w-100">Dodaj vrstu</button>
                        </form>
                    </div>

                    <div class="col-md-3 mb-3">
                        <h6 class="border-bottom pb-2">Nova Pozicija</h6>
                        <form method="POST" action="{{ route('kategorije.pozicija.store') }}">
                            @csrf
                            <select id="grupaSelectPozicija" class="form-select form-select-sm mb-2">
                                <option value="">Izaberi grupu</option>
                                @foreach($grupe as $g)
                                    <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                                @endforeach
                            </select>
                            <select name="vrsta_radova_id" id="vrstaSelectPozicija" class="form-select form-select-sm mb-2" required>
                                <option value="">Izaberi vrstu</option>
                            </select>
                            <input id="pozicijaSifra" type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
                            <input type="text" name="naziv" class="form-control form-control-sm mb-2" placeholder="Naziv" required>
                            <input type="text" name="opis" class="form-control form-control-sm mb-2" placeholder="Opis">
                            <button class="btn btn-success btn-sm w-100">Dodaj poziciju</button>
                        </form>
                    </div>

                    <div class="col-md-3 mb-3">
                        <h6 class="border-bottom pb-2">Nova Podpozicija</h6>
                        <form method="POST" action="{{ route('kategorije.podpozicija.store') }}">
                            @csrf
                            <select id="grupaSelectPodpozicija" class="form-select form-select-sm mb-2">
                                <option value="">Izaberi grupu</option>
                                @foreach($grupe as $g)
                                    <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                                @endforeach
                            </select>
                            <select id="vrstaSelectPodpozicija" class="form-select form-select-sm mb-2">
                                <option value="">Izaberi vrstu</option>
                            </select>
                            <select name="pozicija_radova_id" id="pozicijaSelectPodpozicija" class="form-select form-select-sm mb-2" required>
                                <option value="">Izaberi poziciju</option>
                            </select>
                            <input id="podpozicijaSifra" type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
                            <input type="text" name="naziv" class="form-control form-control-sm mb-2" placeholder="Naziv" required>
                            <button class="btn btn-success btn-sm w-100">Dodaj podpoziciju</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tree browse -->
    <div class="card mb-4">
        <div class="card-header bg-secondary text-white">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Pregled hijerarhije</h5>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <input type="text" id="katTreeSearch" class="form-control form-control-sm" style="min-width:220px;" placeholder="Pretraži šifru / naziv...">
                    <button type="button" class="btn btn-sm btn-light" id="katOpenAll">Otvori sve</button>
                    <button type="button" class="btn btn-sm btn-outline-light" id="katCloseAll">Zatvori sve</button>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            @if($grupe->isEmpty())
                <div class="p-3 text-muted">Nema unetih grupa radova.</div>
            @else
                <div class="list-group list-group-flush" id="katTree">
                    @foreach($grupe as $g)
                        @php $gVrste = $vrsteByGrupa->get($g->id, collect()); @endphp
                        <div class="kat-node kat-grupa" data-search="{{ strtolower(($g->sifra ?? '').' '.($g->naziv ?? '').' '.($g->opis ?? '')) }}">
                            <div class="kat-row kat-row-grupa d-flex align-items-center gap-2 px-3 py-2 border-bottom">
                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 kat-toggle"
                                        data-bs-toggle="collapse" data-bs-target="#grupaBody{{ $g->id }}"
                                        aria-expanded="false" aria-controls="grupaBody{{ $g->id }}">
                                    <span class="kat-chevron">▸</span>
                                </button>
                                <span class="badge bg-dark">{{ $g->sifra ?: '-' }}</span>
                                <strong class="flex-grow-1">{{ $g->naziv }}</strong>
                                <span class="text-muted small">{{ $gVrste->count() }} vrste</span>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editGrupa{{ $g->id }}" title="Izmeni">✏️</button>
                                @if($canManage)
                                <form method="POST" action="{{ route('kategorije.grupa.delete', $g->id) }}" class="d-inline" onsubmit="return confirm('Obrisati grupu? Prvo obrišite vezane vrste ako postoje.');">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Obriši">🗑️</button>
                                </form>
                                @endif
                            </div>
                            <div id="grupaBody{{ $g->id }}" class="collapse kat-children">
                                @if($gVrste->isEmpty())
                                    <div class="text-muted small px-4 py-2">Nema vrsta u ovoj grupi.</div>
                                @else
                                    @foreach($gVrste as $v)
                                        @php $vPoz = $pozicijeByVrsta->get($v->id, collect()); @endphp
                                        <div class="kat-node kat-vrsta" data-search="{{ strtolower(($v->sifra ?? '').' '.($v->naziv ?? '')) }}">
                                            <div class="kat-row kat-row-vrsta d-flex align-items-center gap-2 px-3 py-2 border-bottom">
                                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 kat-toggle"
                                                        data-bs-toggle="collapse" data-bs-target="#vrstaBody{{ $v->id }}"
                                                        aria-expanded="false">
                                                    <span class="kat-chevron">▸</span>
                                                </button>
                                                <span class="badge bg-secondary">{{ $v->sifra ?: '-' }}</span>
                                                <span class="flex-grow-1">{{ $v->naziv }}</span>
                                                <span class="text-muted small">{{ $vPoz->count() }} pozicije</span>
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editVrsta{{ $v->id }}">✏️</button>
                                                @if($canManage)
                                                <form method="POST" action="{{ route('kategorije.vrsta.delete', $v->id) }}" class="d-inline" onsubmit="return confirm('Obrisati ovu vrstu?');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">🗑️</button>
                                                </form>
                                                @endif
                                            </div>
                                            <div id="vrstaBody{{ $v->id }}" class="collapse kat-children">
                                                @if($vPoz->isEmpty())
                                                    <div class="text-muted small px-5 py-2">Nema pozicija.</div>
                                                @else
                                                    @foreach($vPoz as $p)
                                                        @php
                                                            $pPods = $podpozicijeByPozicija->get($p->id, collect());
                                                            $pLabel = $p->opis ?: ($p->naziv ?? '-');
                                                        @endphp
                                                        <div class="kat-node kat-pozicija" data-search="{{ strtolower(($p->sifra ?? '').' '.$pLabel) }}">
                                                            <div class="kat-row kat-row-pozicija d-flex align-items-center gap-2 px-3 py-2 border-bottom">
                                                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 kat-toggle"
                                                                        data-bs-toggle="collapse" data-bs-target="#pozBody{{ $p->id }}"
                                                                        aria-expanded="false">
                                                                    <span class="kat-chevron">▸</span>
                                                                </button>
                                                                <span class="badge bg-info text-dark">{{ $p->sifra ?: '-' }}</span>
                                                                <span class="flex-grow-1">{{ $pLabel }}</span>
                                                                @if($p->jedinica_mere)
                                                                    <span class="badge bg-light text-dark border">JM: {{ $p->jedinica_mere }}</span>
                                                                @endif
                                                                <span class="text-muted small">{{ $pPods->count() }} podpoz.</span>
                                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPozicija{{ $p->id }}">✏️</button>
                                                                @if($canManage)
                                                                <form method="POST" action="{{ route('kategorije.pozicija.delete', $p->id) }}" class="d-inline" onsubmit="return confirm('Obrisati ovu poziciju?');">
                                                                    @csrf
                                                                    <button type="submit" class="btn btn-sm btn-outline-danger">🗑️</button>
                                                                </form>
                                                                @endif
                                                            </div>
                                                            <div id="pozBody{{ $p->id }}" class="collapse kat-children">
                                                                @if($pPods->isEmpty())
                                                                    <div class="text-muted small px-5 py-2 ms-4">Nema podpozicija.</div>
                                                                @else
                                                                    @foreach($pPods as $pp)
                                                                        <div class="kat-node kat-podpozicija" data-search="{{ strtolower(($pp->sifra ?? '').' '.($pp->naziv ?? '')) }}">
                                                                            <div class="kat-row kat-row-pod d-flex align-items-center gap-2 px-3 py-2 border-bottom">
                                                                                <span class="kat-indent"></span>
                                                                                <span class="badge bg-warning text-dark">{{ $pp->sifra ?: '-' }}</span>
                                                                                <span class="flex-grow-1">{{ $pp->naziv }}</span>
                                                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPodpozicija{{ $pp->id }}">✏️</button>
                                                                                @if($canManage)
                                                                                <form method="POST" action="{{ route('kategorije.podpozicija.delete', $pp->id) }}" class="d-inline" onsubmit="return confirm('Obrisati ovu podpoziciju?');">
                                                                                    @csrf
                                                                                    <button type="submit" class="btn btn-sm btn-outline-danger">🗑️</button>
                                                                                </form>
                                                                                @endif
                                                                            </div>
                                                                        </div>
                                                                    @endforeach
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Edit Modals -->
@foreach($grupe as $g)
<div class="modal fade" id="editGrupa{{ $g->id }}" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('kategorije.grupa.update', $g->id) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Izmeni Grupu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Šifra</label>
                        <input type="text" name="sifra" class="form-control" value="{{ $g->sifra }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Naziv</label>
                        <input type="text" name="naziv" class="form-control" value="{{ $g->naziv }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Opis</label>
                        <textarea name="opis" class="form-control" rows="3">{{ $g->opis }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

@foreach($vrste as $v)
<div class="modal fade" id="editVrsta{{ $v->id }}" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('kategorije.vrsta.update', $v->id) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Izmeni Vrstu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Grupa</label>
                        <select name="grupa_radova_id" class="form-select" required>
                            @foreach($grupe as $g)
                                <option value="{{ $g->id }}" {{ $v->grupa_radova_id == $g->id ? 'selected' : '' }}>{{ $g->sifra }} - {{ $g->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Šifra</label>
                        <input type="text" name="sifra" class="form-control" value="{{ $v->sifra }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Naziv</label>
                        <input type="text" name="naziv" class="form-control" value="{{ $v->naziv }}" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

@foreach($pozicije as $p)
<div class="modal fade" id="editPozicija{{ $p->id }}" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('kategorije.pozicija.update', $p->id) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Izmeni Poziciju</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Vrsta</label>
                        <select name="vrsta_radova_id" class="form-select" required>
                            @foreach($vrste as $v)
                                <option value="{{ $v->id }}" {{ $p->vrsta_radova_id == $v->id ? 'selected' : '' }}>{{ $v->sifra }} - {{ $v->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Šifra</label>
                        <input type="text" name="sifra" class="form-control" value="{{ $p->sifra }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Naziv</label>
                        <input type="text" name="naziv" class="form-control" value="{{ $p->naziv }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Opis</label>
                        <input type="text" name="opis" class="form-control" value="{{ $p->opis }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

@foreach($podpozicije as $pp)
<div class="modal fade" id="editPodpozicija{{ $pp->id }}" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('kategorije.podpozicija.update', $pp->id) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Izmeni Podpoziciju</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Pozicija</label>
                        <select name="pozicija_radova_id" class="form-select" required>
                            @foreach($pozicije as $p)
                                <option value="{{ $p->id }}" {{ $pp->pozicija_radova_id == $p->id ? 'selected' : '' }}>{{ $p->sifra }} - {{ $p->opis ?: $p->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Šifra</label>
                        <input type="text" name="sifra" class="form-control" value="{{ $pp->sifra }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Naziv</label>
                        <input type="text" name="naziv" class="form-control" value="{{ $pp->naziv }}" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

<script>
(function () {
    // Chevron rotation when collapse opens/closes
    document.querySelectorAll('.kat-children').forEach(function (el) {
        el.addEventListener('show.bs.collapse', function () {
            const btn = document.querySelector('[data-bs-target="#' + el.id + '"] .kat-chevron');
            if (btn) btn.textContent = '▾';
        });
        el.addEventListener('hide.bs.collapse', function () {
            const btn = document.querySelector('[data-bs-target="#' + el.id + '"] .kat-chevron');
            if (btn) btn.textContent = '▸';
        });
    });

    function setAll(open) {
        document.querySelectorAll('#katTree .kat-children').forEach(function (el) {
            const inst = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
            open ? inst.show() : inst.hide();
        });
    }
    document.getElementById('katOpenAll')?.addEventListener('click', function () { setAll(true); });
    document.getElementById('katCloseAll')?.addEventListener('click', function () { setAll(false); });

    // Search: show matching nodes + ancestors; auto-expand ancestors of matches
    const searchEl = document.getElementById('katTreeSearch');
    searchEl?.addEventListener('input', function () {
        const q = (this.value || '').trim().toLowerCase();
        const nodes = document.querySelectorAll('#katTree .kat-node');
        if (!q) {
            nodes.forEach(function (n) { n.style.display = ''; });
            setAll(false);
            return;
        }
        nodes.forEach(function (n) { n.style.display = 'none'; n.dataset.match = '0'; });
        nodes.forEach(function (n) {
            const hay = n.getAttribute('data-search') || '';
            if (hay.includes(q)) {
                n.dataset.match = '1';
                n.style.display = '';
                let parent = n.parentElement;
                while (parent) {
                    if (parent.classList && parent.classList.contains('kat-node')) {
                        parent.style.display = '';
                    }
                    if (parent.classList && parent.classList.contains('kat-children')) {
                        const inst = bootstrap.Collapse.getOrCreateInstance(parent, { toggle: false });
                        inst.show();
                    }
                    parent = parent.parentElement;
                }
                // also show children of a matched group/vrsta so context is visible
                n.querySelectorAll(':scope > .kat-children > .kat-node').forEach(function (child) {
                    child.style.display = '';
                });
            }
        });
    });
})();

// Cascading dropdowns for Pozicija form
document.getElementById('grupaSelectPozicija').addEventListener('change', function() {
    const grupaId = this.value;
    const vrstaSelect = document.getElementById('vrstaSelectPozicija');

    vrstaSelect.innerHTML = '<option value="">Izaberi vrstu</option>';

    if (grupaId) {
        fetch(`/ajax/vrste-radova/${grupaId}`)
            .then(response => response.json())
            .then(data => {
                data.forEach(vrsta => {
                    const option = document.createElement('option');
                    option.value = vrsta.id;
                    option.textContent = `${vrsta.sifra} - ${vrsta.naziv}`;
                    vrstaSelect.appendChild(option);
                });
                const opts = Array.from(vrstaSelect.options).filter(o => o.value);
                if (opts.length === 1) {
                    vrstaSelect.value = opts[0].value;
                    vrstaSelect.dispatchEvent(new Event('change'));
                }
            });
    }
});

document.getElementById('grupaSelectPodpozicija').addEventListener('change', function() {
    const grupaId = this.value;
    const vrstaSelect = document.getElementById('vrstaSelectPodpozicija');
    const pozicijaSelect = document.getElementById('pozicijaSelectPodpozicija');

    vrstaSelect.innerHTML = '<option value="">Izaberi vrstu</option>';
    pozicijaSelect.innerHTML = '<option value="">Izaberi poziciju</option>';

    if (grupaId) {
        fetch(`/ajax/vrste-radova/${grupaId}`)
            .then(response => response.json())
            .then(data => {
                data.forEach(vrsta => {
                    const option = document.createElement('option');
                    option.value = vrsta.id;
                    option.textContent = `${vrsta.sifra} - ${vrsta.naziv}`;
                    vrstaSelect.appendChild(option);
                });
                const opts = Array.from(vrstaSelect.options).filter(o => o.value);
                if (opts.length === 1) {
                    vrstaSelect.value = opts[0].value;
                    vrstaSelect.dispatchEvent(new Event('change'));
                }
            });
    }
});

document.getElementById('vrstaSelectPodpozicija').addEventListener('change', function() {
    const vrstaId = this.value;
    const pozicijaSelect = document.getElementById('pozicijaSelectPodpozicija');

    pozicijaSelect.innerHTML = '<option value="">Izaberi poziciju</option>';

    if (vrstaId) {
        fetch(`/ajax/pozicije-radova/${vrstaId}`)
            .then(response => response.json())
            .then(data => {
                data.forEach(pozicija => {
                    const option = document.createElement('option');
                    option.value = pozicija.id;
                    option.textContent = `${pozicija.sifra} - ${pozicija.opis || pozicija.naziv || ''}`;
                    pozicijaSelect.appendChild(option);
                });
                const opts = Array.from(pozicijaSelect.options).filter(o => o.value);
                if (opts.length === 1) {
                    pozicijaSelect.value = opts[0].value;
                    pozicijaSelect.dispatchEvent(new Event('change'));
                }
            });
    }
});

async function getNextSifra(level, params = {}) {
    try {
        const url = new URL("{{ route('kategorije.next_sifra') }}", window.location.origin);
        url.searchParams.set('level', level);
        Object.keys(params).forEach(k => { if (params[k]) url.searchParams.set(k, params[k]); });
        const res = await fetch(url.toString());
        if (!res.ok) return null;
        const data = await res.json();
        return data.sifra || null;
    } catch (e) {
        console.error('nextSifra error', e);
        return null;
    }
}

(async function() {
    const el = document.getElementById('grupaSifra');
    if (el && !el.value) {
        const s = await getNextSifra('grupa');
        if (s) el.value = s;
    }
})();

document.getElementById('grupaSelectVrsta').addEventListener('change', async function() {
    const gid = this.value;
    const target = document.getElementById('vrstaSifra');
    if (!gid || !target) return;
    const s = await getNextSifra('vrsta', { grupa_id: gid });
    if (s) target.value = s;
});

document.getElementById('vrstaSelectPozicija').addEventListener('change', async function() {
    const vid = this.value;
    const target = document.getElementById('pozicijaSifra');
    if (!vid || !target) return;
    const s = await getNextSifra('pozicija', { vrsta_id: vid });
    if (s) target.value = s;
});

document.getElementById('pozicijaSelectPodpozicija').addEventListener('change', async function() {
    const pid = this.value;
    const target = document.getElementById('podpozicijaSifra');
    if (!pid || !target) return;
    const s = await getNextSifra('podpozicija', { pozicija_id: pid });
    if (s) target.value = s;
});
</script>

<style>
.kat-row-grupa { background: #f8f9fa; }
.kat-row-vrsta { padding-left: 1.75rem !important; background: #fff; }
.kat-row-pozicija { padding-left: 3rem !important; background: #fcfcfc; }
.kat-row-pod { padding-left: 4.5rem !important; }
.kat-chevron {
    display: inline-block;
    width: 1rem;
    font-size: 0.85rem;
    color: #495057;
}
.kat-indent { display: inline-block; width: 1rem; }
.kat-toggle:focus { box-shadow: none; }
.kat-row:hover { background: #eef3f8 !important; }
#katTree .badge { font-weight: 500; }
</style>
@endsection
