@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <h2 class="mb-4">Kategorije Radova</h2>

    <!-- Search Section -->
    <div class="card mb-4">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">🔍 Pretraga</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-2">
                    <input type="text" id="searchGrupa" class="form-control" placeholder="Pretraži grupe...">
                </div>
                <div class="col-md-3 mb-2">
                    <input type="text" id="searchVrsta" class="form-control" placeholder="Pretraži vrste...">
                </div>
                <div class="col-md-3 mb-2">
                    <input type="text" id="searchPozicija" class="form-control" placeholder="Pretraži pozicije...">
                </div>
                <div class="col-md-3 mb-2">
                    <input type="text" id="searchPodpozicija" class="form-control" placeholder="Pretraži podpozicije...">
                </div>
            </div>
        </div>
    </div>

    <!-- Create Forms Section -->
    <div class="card mb-4">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">➕ Dodaj Nove Kategorije</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <!-- Dodaj Grupu -->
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

                <!-- Dodaj Vrstu -->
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

                <!-- Dodaj Poziciju -->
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

                <!-- Dodaj Podpoziciju -->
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

    <!-- Tables Section -->
    <div class="row">
        <!-- Grupe Radova Table -->
        <div class="col-md-3 mb-4">
            <div class="card h-100">
                <div class="card-header bg-secondary text-white">
                    <h6 class="mb-0">Grupe Radova ({{ $grupe->count() }})</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-sm table-hover mb-0" id="grupeTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Šifra</th>
                                    <th>Naziv</th>
                                    <th>Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($grupe as $g)
                                <tr class="grupa-row">
                                    <td><strong>{{ $g->sifra }}</strong></td>
                                    <td>{{ $g->naziv }}</td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editGrupa{{ $g->id }}">
                                            ✏️
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vrste Radova Table -->
        <div class="col-md-3 mb-4">
            <div class="card h-100">
                <div class="card-header bg-secondary text-white">
                    <h6 class="mb-0">Vrste Radova ({{ $vrste->count() }})</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-sm table-hover mb-0" id="vrsteTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Šifra</th>
                                    <th>Naziv</th>
                                    <th>Grupa</th>
                                    <th>Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($vrste as $v)
                                <tr class="vrsta-row">
                                    <td><strong>{{ $v->sifra }}</strong></td>
                                    <td>{{ $v->naziv }}</td>
                                    <td><small class="text-muted">{{ $v->grupaRadova->naziv ?? '-' }}</small></td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editVrsta{{ $v->id }}">
                                            ✏️
                                        </button>
                                        @if(auth()->user()->hasRole(['admin', 'superadmin']))
                                        <form method="POST" action="{{ route('kategorije.vrsta.delete', $v->id) }}" style="display:inline;" onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovu vrstu?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Obriši">
                                                🗑️
                                            </button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pozicije Radova Table -->
        <div class="col-md-3 mb-4">
            <div class="card h-100">
                <div class="card-header bg-secondary text-white">
                    <h6 class="mb-0">Pozicije Radova ({{ $pozicije->count() }})</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-sm table-hover mb-0" id="pozicijeTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Šifra</th>
                                    <th>Opis</th>
                                    <th>Vrsta</th>
                                    <th>Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pozicije as $p)
                                <tr class="pozicija-row">
                                    <td><strong>{{ $p->sifra }}</strong></td>
                                    <td>{{ $p->opis }}</td>
                                    <td><small class="text-muted">{{ $p->vrstaRadova->naziv ?? '-' }}</small></td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPozicija{{ $p->id }}">
                                            ✏️
                                        </button>
                                        @if(auth()->user()->hasRole(['admin', 'superadmin']))
                                        <form method="POST" action="{{ route('kategorije.pozicija.delete', $p->id) }}" style="display:inline;" onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovu poziciju?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Obriši">
                                                🗑️
                                            </button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Podpozicije Radova Table -->
        <div class="col-md-3 mb-4">
            <div class="card h-100">
                <div class="card-header bg-secondary text-white">
                    <h6 class="mb-0">Podpozicije Radova ({{ $podpozicije->count() }})</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-sm table-hover mb-0" id="podpozicijeTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Šifra</th>
                                    <th>Naziv</th>
                                    <th>Pozicija</th>
                                    <th>Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($podpozicije as $pp)
                                <tr class="podpozicija-row">
                                    <td><strong>{{ $pp->sifra }}</strong></td>
                                    <td>{{ $pp->naziv }}</td>
                                    <td><small class="text-muted">{{ $pp->pozicijaRadova->opis ?? '-' }}</small></td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPodpozicija{{ $pp->id }}">
                                            ✏️
                                        </button>
                                        @if(auth()->user()->hasRole(['admin', 'superadmin']))
                                        <form method="POST" action="{{ route('kategorije.podpozicija.delete', $pp->id) }}" style="display:inline;" onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovu podpoziciju?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Obriši">
                                                🗑️
                                            </button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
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
                @method('PUT')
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
                @method('PUT')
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
                @method('PUT')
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
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title">Izmeni Podpoziciju</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Pozicija</label>
                        <select name="pozicija_radova_id" class="form-select" required>
                            @foreach($pozicije as $p)
                                <option value="{{ $p->id }}" {{ $pp->pozicija_radova_id == $p->id ? 'selected' : '' }}>{{ $p->sifra }} - {{ $p->opis }}</option>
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
                // if only one real option returned, select it and dispatch change
                const opts = Array.from(vrstaSelect.options).filter(o => o.value);
                if (opts.length === 1) {
                    vrstaSelect.value = opts[0].value;
                    vrstaSelect.dispatchEvent(new Event('change'));
                }
            });
    }
});

// Cascading dropdowns for Podpozicija form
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
                    option.textContent = `${pozicija.sifra} - ${pozicija.opis}`;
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

// Search functionality
document.getElementById('searchGrupa').addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    document.querySelectorAll('.grupa-row').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
});

// Helper: fetch next sifra from server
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

// Autofill Grupa sifra on page load
(async function() {
    const el = document.getElementById('grupaSifra');
    if (el && !el.value) {
        const s = await getNextSifra('grupa');
        if (s) el.value = s;
    }
})();

// When grupa is selected for Vrsta, fetch next sifra for that grupa
document.getElementById('grupaSelectVrsta').addEventListener('change', async function() {
    const gid = this.value;
    const target = document.getElementById('vrstaSifra');
    if (!gid || !target) return;
    const s = await getNextSifra('vrsta', { grupa_id: gid });
    if (s) target.value = s;
});

// When vrsta chosen for Pozicija, fetch next sifra for that vrsta
document.getElementById('vrstaSelectPozicija').addEventListener('change', async function() {
    const vid = this.value;
    const target = document.getElementById('pozicijaSifra');
    if (!vid || !target) return;
    const s = await getNextSifra('pozicija', { vrsta_id: vid });
    if (s) target.value = s;
});

// When pozicija chosen for Podpozicija, fetch next sifra for that pozicija
document.getElementById('pozicijaSelectPodpozicija').addEventListener('change', async function() {
    const pid = this.value;
    const target = document.getElementById('podpozicijaSifra');
    if (!pid || !target) return;
    const s = await getNextSifra('podpozicija', { pozicija_id: pid });
    if (s) target.value = s;
});

document.getElementById('searchVrsta').addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    document.querySelectorAll('.vrsta-row').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
});

document.getElementById('searchPozicija').addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    document.querySelectorAll('.pozicija-row').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
});

document.getElementById('searchPodpozicija').addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    document.querySelectorAll('.podpozicija-row').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
});
</script>

<style>
.table-responsive::-webkit-scrollbar {
    width: 8px;
}
.table-responsive::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 4px;
}
.sticky-top {
    position: sticky;
    top: 0;
    z-index: 10;
}
</style>
@endsection
