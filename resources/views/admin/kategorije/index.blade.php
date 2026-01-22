@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">Kategorije Radova</h2>
        <div class="btn-group">
            <a href="{{ route('uputstvo.kreiranje-kategorija') }}" class="btn btn-sm btn-warning btn-outline-dark" target="_blank">
                <i class="bi bi-book"></i> Uputstvo
            </a>
            <a href="{{ route('kategorije.export') }}" class="btn btn-sm btn-success">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
        </div>
    </div>

    <!-- Search Section -->
    <div class="card mb-4">
        <div class="card-header bg-warning text-dark">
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
        <div class="card-header bg-warning text-dark">
            <h5 class="mb-0">➕ Dodaj Nove Kategorije</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <!-- Dodaj Grupu -->
                <div class="col-md-3 mb-3">
                    <h6 class="border-bottom pb-2">Nova Grupa</h6>
                    <form method="POST" action="{{ route('kategorije.grupa.store') }}">
                        @csrf
                        <input type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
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
                        <select name="grupa_radova_id" class="form-select form-select-sm mb-2" required>
                            <option value="">Izaberi grupu</option>
                            @foreach($grupe as $g)
                                <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
                        <input type="text" name="naziv" class="form-control form-control-sm mb-2" placeholder="Naziv" required>
                        <button class="btn btn-success btn-sm w-100">Dodaj vrstu</button>
                    </form>
                </div>

                <!-- Dodaj Poziciju -->
                <div class="col-md-3 mb-3">
                    <h6 class="border-bottom pb-2">Nova Pozicija</h6>
                    <form method="POST" action="{{ route('kategorije.pozicija.store') }}">
                        @csrf
                        <select name="vrsta_radova_id" class="form-select form-select-sm mb-2" required>
                            <option value="">Izaberi vrstu</option>
                            @foreach($vrste as $v)
                                <option value="{{ $v->id }}">{{ $v->sifra }} - {{ $v->naziv }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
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
                        <select name="pozicija_radova_id" class="form-select form-select-sm mb-2" required>
                            <option value="">Izaberi poziciju</option>
                            @foreach($pozicije as $p)
                                <option value="{{ $p->id }}">{{ $p->sifra }} - {{ $p->opis }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="sifra" class="form-control form-control-sm mb-2" placeholder="Šifra" required>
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
                <div class="card-header bg-warning text-dark">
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
                                        <button class="btn btn-sm btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#editGrupa{{ $g->id }}">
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
                <div class="card-header bg-warning text-dark">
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
                                        <button class="btn btn-sm btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#editVrsta{{ $v->id }}">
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

        <!-- Pozicije Radova Table -->
        <div class="col-md-3 mb-4">
            <div class="card h-100">
                <div class="card-header bg-warning text-dark">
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
                                        <button class="btn btn-sm btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#editPozicija{{ $p->id }}">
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

        <!-- Podpozicije Radova Table -->
        <div class="col-md-3 mb-4">
            <div class="card h-100">
                <div class="card-header bg-warning text-dark">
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
                                        <button class="btn btn-sm btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#editPodpozicija{{ $pp->id }}">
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
    </div>
</div>

<!-- Edit Modals -->
                </div>
            @endforeach
            <form method="POST" action="{{ route('kategorije.pozicija.store') }}" class="mt-3">
                @csrf
                <select name="vrsta_radova_id" id="pozicijaVrstaId" class="form-control mb-2">
                    <option value="">Izaberi vrstu</option>
                    @foreach($vrste as $v)
                        <option value="{{ $v->id }}">{{ $v->sifra }} - {{ $v->naziv }}</option>
                    @endforeach
                </select>
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove pozicije">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove pozicije">
                <input type="text" name="opis" class="form-control mb-2" placeholder="Opis nove pozicije">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj poziciju</small></button>
            </form>
        </div>

        {{-- Podpozicije radova --}}
        <div class="col-md-3 mb-4">
            <h5>Podpozicije radova</h5>
            @foreach($podpozicije as $pp)
                <div class="d-flex align-items-center mb-1">
                    <span class="me-2">{{ $pp->sifra }} - {{ $pp->naziv }} ({{ $pp->pozicijaRadova->opis ?? '' }})</span>
                    <button class="btn btn-sm btn-warning text-dark me-1" data-bs-toggle="collapse" data-bs-target="#editPodpozicija{{ $pp->id }}">Edit</button>
                </div>
                <div class="collapse mb-2" id="editPodpozicija{{ $pp->id }}">
                    <form method="POST" action="{{ route('kategorije.podpozicija.update', $pp->id) }}">
                        @csrf
                        @method('PUT')
                        <div class="input-group input-group-sm">
                            <select name="pozicija_radova_id" class="form-control">
                                @foreach($pozicije as $p)
                                    <option value="{{ $p->id }}" {{ $pp->pozicija_radova_id == $p->id ? 'selected' : '' }}>{{ $p->sifra }} - {{ $p->opis }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="sifra" class="form-control" value="{{ $pp->sifra }}">
                            <input type="text" name="naziv" class="form-control" value="{{ $pp->naziv }}">
                            <button class="btn btn-warning">Sačuvaj</button>
                        </div>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('kategorije.podpozicija.store') }}" class="mt-3">
                @csrf
                <select name="pozicija_radova_id" id="podpozicijaPozicijaId" class="form-control mb-2">
                    <option value="">Izaberi poziciju</option>
                    @foreach($pozicije as $p)
                        <option value="{{ $p->id }}">{{ $p->sifra }} - {{ $p->opis }}</option>
                    @endforeach
                </select>
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove podpozicije">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove podpozicije">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj podpoziciju</small></button>
            </form>
        </div>

    </div>

    {{-- Hijerarhijski prikaz --}}
    <div class="mt-5">
        <h4>Hijerarhijski prikaz kategorija</h4>
        <ul>
            @foreach($grupe as $g)
                <li>{{ $g->sifra }} - {{ $g->naziv }}
                    <ul>
                        @foreach($vrste->where('grupa_radova_id', $g->id) as $v)
                            <li>{{ $v->sifra }} - {{ $v->naziv }}
                                <ul>
                                    @foreach($pozicije->where('vrsta_radova_id', $v->id) as $p)
                                        <li>{{ $p->sifra }} - {{ $p->opis }}
                                            <ul>
                                                @foreach($podpozicije->where('pozicija_radova_id', $p->id) as $pp)
                                                    <li>{{ $pp->sifra }} - {{ $pp->naziv }}</li>
                                                @endforeach
                                            </ul>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </div>
</div>

<style>
.form-control { font-size: 0.8rem; }
.input-group-sm > .form-control { font-size: 0.8rem; }
</style>
@push('scripts')
<script>
function validateSifra(sifra, type) {
    if (!sifra) return false;
    if (type === 'grupa') return /^\d+\.0\.0\.$/.test(sifra);
    if (type === 'vrsta') return /^\d+\.\d+\.0\.$/.test(sifra);
    if (type === 'pozicija') return /^\d+\.\d+\.\d+\.$/.test(sifra);
    if (type === 'podpozicija') return /^\d+\.\d+\.\d+\.\d+\.$/.test(sifra);
    return false;
}
function showSifraError(input, message) {
    let alert = input.parentNode.querySelector('.sifra-alert');
    if (!alert) {
        alert = document.createElement('div');
        alert.className = 'alert alert-danger py-1 px-2 mt-1 sifra-alert';
        alert.style.fontSize = '0.85em';
        input.parentNode.appendChild(alert);
    }
    alert.innerText = message;
    input.classList.add('is-invalid');
}
function hideSifraError(input) {
    let alert = input.parentNode.querySelector('.sifra-alert');
    if (alert) alert.remove();
    input.classList.remove('is-invalid');
}
// Grupa
const grupaInput = document.querySelector('form[action*="grupa.store"] input[name="sifra"]');
if (grupaInput) {
    grupaInput.addEventListener('input', function() {
        if (!validateSifra(this.value.trim(), 'grupa')) {
            showSifraError(this, 'Šifra grupe mora biti u formatu X.0.0. (npr. 1.0.0.)');
        } else {
            hideSifraError(this);
        }
    });
}
// Vrsta
const vrstaInput = document.querySelector('form[action*="vrsta.store"] input[name="sifra"]');
if (vrstaInput) {
    vrstaInput.addEventListener('input', function() {
        if (!validateSifra(this.value.trim(), 'vrsta')) {
            showSifraError(this, 'Šifra vrste mora biti u formatu X.Y.0. (npr. 1.1.0.)');
        } else {
            hideSifraError(this);
        }
    });
}
// Pozicija
const pozicijaInput = document.querySelector('form[action*="pozicija.store"] input[name="sifra"]');
if (pozicijaInput) {
    pozicijaInput.addEventListener('input', function() {
        if (!validateSifra(this.value.trim(), 'pozicija')) {
            showSifraError(this, 'Šifra pozicije mora biti u formatu X.Y.Z. (npr. 1.1.1.)');
        } else {
            hideSifraError(this);
        }
    });
}
// Podpozicija
const podpozicijaInput = document.querySelector('form[action*="podpozicija.store"] input[name="sifra"]');
if (podpozicijaInput) {
    podpozicijaInput.addEventListener('input', function() {
        if (!validateSifra(this.value.trim(), 'podpozicija')) {
            showSifraError(this, 'Šifra podpozicije mora biti u formatu X.Y.Z.W. (npr. 1.1.1.1.)');
        } else {
            hideSifraError(this);
        }
    });
}
</script>
@endpush
@endsection
