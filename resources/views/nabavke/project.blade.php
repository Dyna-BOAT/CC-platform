@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h2>Plan nabavke materijala</h2>
    <div class="mb-3">
        <a href="{{ route('plan-nabavka.template.download', $projectId) }}" class="btn btn-sm btn-outline-secondary">
            Preuzmi šablon za import (Excel)
        </a>

        <form action="{{ route('plan-nabavka.import', $projectId) }}" method="POST" enctype="multipart/form-data" class="d-inline-block ms-2">
            @csrf
            <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control form-control-sm d-inline-block" style="width:280px;">
            <button class="btn btn-sm btn-warning btn-outline-dark">Uvezi</button>
        </form>
    </div>
</div>
<div class="" style="background-color:#f8f9fa">
    <ul class="nav nav-tabs mb-3" id="planTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-osnovno" data-bs-toggle="tab" data-bs-target="#osnovno" type="button" role="tab" aria-controls="osnovno" aria-selected="true">Osnovni podaci</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-placanja" data-bs-toggle="tab" data-bs-target="#placanja" type="button" role="tab" aria-controls="placanja" aria-selected="false">Plaćanja</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-porudzbenice" data-bs-toggle="tab" data-bs-target="#porudzbenice" type="button" role="tab" aria-controls="porudzbenice" aria-selected="false">Porudžbenice</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-ponude" data-bs-toggle="tab" data-bs-target="#ponude" type="button" role="tab" aria-controls="ponude" aria-selected="false">Ponude</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-naplata" data-bs-toggle="tab" data-bs-target="#naplata" type="button" role="tab" aria-controls="naplata" aria-selected="false">Naplata</button>
        </li>
    </ul>

    <div class="tab-content">
        <form method="GET" action="{{ route('plan-nabavka.project.show', $projectId) }}" class="mb-3">
            <div class="row g-2">
                <div class="col-auto">
                    <input type="text" name="grupa" value="{{ request('grupa') }}" class="form-control form-control-sm" placeholder="Grupa radova">
                </div>
                <div class="col-auto">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Svi statusi</option>
                        <option value="Planirano" {{ request('status')=='Planirano' ? 'selected' : '' }}>Planirano</option>
                        <option value="Podizvodjac ugovoreno" {{ request('status')=='podizvodjac ugovoreno' ? 'selected' : '' }}>Podizvođač - Ugovoreno</option>
                        <!-- dodaj ostale statuse koje koristiš -->
                    </select>
                </div>
                <div class="col-auto">
                    <label class="form-label small mb-0">Datum isporuke od:</label>
                    <input type="date" name="datum_isporuke_od" value="{{ request('datum_isporuke_od') }}" class="form-control form-control-sm">
                </div>
                <div class="col-auto">
                    <label class="form-label small mb-0">Datum isporuke do:</label>
                    <input type="date" name="datum_isporuke_do" value="{{ request('datum_isporuke_do') }}" class="form-control form-control-sm">
                </div>
                <div class="col-auto">
                    <button class="btn btn-sm btn-primary">Filtriraj</button>
                    <a href="{{ route('plan-nabavka.project.show', $projectId) }}" class="btn btn-sm btn-secondary">Reset</a>
                </div>
            </div>
        </form>
        <div class="tab-pane fade show active" id="osnovno" role="tabpanel" aria-labelledby="tab-osnovno">
            <form method="POST" action="{{ route('plan_nabavkas.update', $projectId) }}">
                @csrf
                @method('PUT')
                @php
                $partners = \App\Models\PoslovniPartner::whereIn('tip', ['dobavljac','podizvodjac'])->orderBy('naziv')->get();
                @endphp
                <div class="table w-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <button type="button" id="toggleNewPlanRow" class="btn btn-sm btn-outline-primary">Dodaj novu stavku</button>
                        </div>
                        <div class="text-muted small">Unesite nove stavke u poslednjem redu nakon što kliknete "Dodaj novu stavku"</div>
                    </div>
                    <div class="table-scroll-wrapper w-100">
                        <table class="table table-bordered table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Grupa radova</th>
                                    <th>Pozicija</th>
                                    <th>Jedinica mere</th>
                                    <th>Količina</th>
                                    <th>Datum isporuke</th>
                                    <th>Datum ugovaranja</th>
                                    <th>Status</th>
                                    <th>Napomena</th>
                                    <th>Dobavljač-Izvođač</th>
                                    <th>Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($plans as $plan)
                                <tr>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][grupa_radova]" value="{{ $plan->grupa_radova }}" class="form-control">
                                    </td>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][pozicija]" value="{{ $plan->pozicija ?? '' }}" class="form-control">
                                    </td>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][jedinica_mere]" value="{{ $plan->jedinica_mere }}" class="form-control">
                                    </td>
                                    <td>
                                        <input type="text" inputmode="decimal" name="plans[{{ $plan->id }}][proverene_kolicine]" value="{{ $plan->proverene_kolicine ?? $plan->kolicina ? number_format($plan->proverene_kolicine ?? $plan->kolicina, 2, ',', '.') : '' }}" class="form-control localized-number">
                                    </td>
                                    <td>
                                        <input type="date" name="plans[{{ $plan->id }}][datum_isporuke]" value="{{ $plan->datum_isporuke }}" class="form-control">
                                    </td>
                                    <td>
                                        <input type="date" name="plans[{{ $plan->id }}][datum_ugovaranja]" value="{{ $plan->datum_ugovaranja }}" class="form-control">
                                    </td>
                                    <td>
                                        <select name="plans[{{ $plan->id }}][status]" class="form-control">
                                            @foreach(['Poruceno','Planirano','Isporuceno','Otkazano', 'podizvodjac'] as $status)
                                            <option value="{{ $status }}" {{ $plan->status == $status ? 'selected' : '' }}>{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][napomena]" value="{{ $plan->napomena ?? $plan->opis_materijala }}" class="form-control">
                                    </td>
                                    <td>
                                        <select name="plans[{{ $plan->id }}][poslovni_partner_id]" class="form-control poslovni-partner-select">
                                            <option value="">-- Odaberi --</option>
                                            @foreach($partners as $partner)
                                            <option value="{{ $partner->id }}" {{ $plan->poslovni_partner_id == $partner->id ? 'selected' : '' }}>{{ $partner->naziv ?? $partner->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <form action="{{ route('plan-nabavka.approve', $plan->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-success" type="submit">Odobri</button>
                                        </form>

                                        @if(auth()->user() && auth()->user()->hasRole('admin'))
                                        <form action="{{ route('plan-nabavka.destroy', $plan->id) }}" method="POST" class="d-inline ms-1" onsubmit="return confirm('Da li ste sigurni da želite obrisati ovu stavku?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-danger" type="submit">Obriši</button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                                <tr class="table-success">
                                    <td><input type="text" name="new[grupa_radova]" class="form-control"></td>
                                    <td><input type="text" name="new[pozicija_predmera]" class="form-control"></td>
                                    <td><input type="text" name="new[jedinica_mere]" class="form-control"></td>
                                    <td><input type="text" inputmode="decimal" name="new[proverene_kolicine]" class="form-control localized-number"></td>
                                    <td><input type="date" name="new[datum_isporuke]" class="form-control"></td>
                                    <td><input type="date" name="new[datum_ugovaranja]" class="form-control"></td>
                                    <td>
                                        <select name="new[status]" class="form-control">
                                            <option value="">--</option>
                                            @foreach(['Poruceno','Planirano','Isporuceno','Otkazano'] as $status)
                                            <option value="{{ $status }}">{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="text" name="new[napomena]" class="form-control"></td>
                                    <td>
                                        <select name="new[poslovni_partner_id]" class="form-control poslovni-partner-select">
                                            <option value="">-- Odaberi --</option>
                                            @foreach($partners as $partner)
                                            <option value="{{ $partner->id }}">{{ $partner->naziv ?? $partner->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" class="btn btn-warning btn-outline-dark mt-3">Sačuvaj izmene</button>
            </form>

            <div class="mt-3">
                {{ $plans->links('pagination.custom') }}
            </div>

        </div>

        <div class="tab-pane fade" id="placanja" role="tabpanel" aria-labelledby="tab-placanja">
            <h5>Plaćanja</h5>
            <p>Ovdje će biti prikaz i upravljanje plaćanjima vezanim za stavke.</p>
            <!-- TODO: implement payments UI -->
        </div>

        <div class="tab-pane fade" id="porudzbenice" role="tabpanel" aria-labelledby="tab-porudzbenice">
            <h5>Porudžbenice</h5>
            <p>Ovdje će biti porudžbenice / narudžbe za stavke.</p>
            <!-- TODO: implement purchase order UI -->
        </div>

        <div class="tab-pane fade" id="ponude" role="tabpanel" aria-labelledby="tab-ponude">
            <h5>Ponude</h5>
            <p>Ovdje će biti ponude (offeri) povezane sa stavkama.</p>
            <!-- TODO: implement offers UI -->
        </div>

        <div class="tab-pane fade" id="naplata" role="tabpanel" aria-labelledby="tab-naplata">
            <h5>Naplata</h5>
            <p>Ovdje će biti naplata / evidencija plaćanja i preostalih dugovanja.</p>
            <!-- TODO: implement collection UI -->
        </div>

    </div>

</div>
<style>
    td {
        min-width: 150px;
    }

    .table-scroll-wrapper {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        overflow-y: auto;
        max-height: calc(100vh - 220px);
        position: relative;
    }

    /* tabela NE sme da širi stranu */
    .table {
        width: max-content;
        min-width: 100%;
        table-layout: fixed;
    }

    /* zaglavlje */
    .table thead th {
        position: sticky;
        top: 0;
        background: #f8f9fa;
        z-index: 5;
    }

    /* osnovna širina kolona */
    .table th,
    .table td {
        min-width: 150px;
        white-space: nowrap;
    }

    /* 1️⃣ POZICIJA – fiksna */
    .table th:nth-child(1),
    .table td:nth-child(1) {
        position: sticky;
        left: 0;
        z-index: 6;
        background: #fff;
    }

    /* 2️⃣ NAZIV MATERIJALA – fiksna */
    .table th:nth-child(2),
    .table td:nth-child(2) {
        position: sticky;
        left: 150px;
        /* mora = širina prve kolone */
        z-index: 6;
        background: #fff;
    }

    /* header preko body */
    .table thead th:nth-child(1),
    .table thead th:nth-child(2) {
        z-index: 7;
    }

    .table-wrapper {
        max-height: calc(100vh - 220px);
        /* da ostane u ekranu */
        overflow: auto;
        border: 1px solid #dee2e6;
        background: #fff;
    }

    /* da header ostane vidljiv */
    .table thead th {
        position: sticky;
        top: 0;
        background: #f8f9fa;
        z-index: 2;
    }

    /* kolone ne budu zbijene */
    td,
    th {
        min-width: 150px;
        white-space: nowrap;
        padding: 0 !important;
    }

    .table th:first-child,
    .table td:first-child {
        position: sticky;
        left: 0;
        background: #fff;
        z-index: 3;
    }

    .table thead th:first-child {
        z-index: 4;
    }
</style>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // initialize select2 for poslovni partner selects (searchable dropdown)
        if (window.jQuery && typeof jQuery().select2 === 'function') {
            $('.poslovni-partner-select').select2({
                width: 'resolve',
                placeholder: '-- Odaberi --',
                allowClear: true,
                theme: 'bootstrap-5'
            });
        }
        // Localized number formatting for količine
        function parseLocalizedToPlain(val) {
            if (val === null || val === undefined) return '';
            val = String(val).trim();
            if (val === '') return '';
            val = val.replace(/\u00A0/g, '').replace(/\s/g, '');
            val = val.replace(/\./g, '').replace(/,/g, '.');
            val = val.replace(/[^0-9\.\-]/g, '');
            return val;
        }

        function formatPlainToLocalized(val) {
            if (val === null || val === undefined || val === '') return '';
            let n = Number(parseLocalizedToPlain(val));
            if (isNaN(n)) return val;
            return n.toLocaleString('de-DE', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        document.querySelectorAll('.localized-number').forEach(function(el) {
            if (el.value && el.value !== '') el.value = formatPlainToLocalized(el.value);
            el.addEventListener('focus', function() {
                el.value = parseLocalizedToPlain(el.value);
            });
            el.addEventListener('blur', function() {
                el.value = formatPlainToLocalized(el.value);
            });
        });

        // Normalize before submit
        document.querySelectorAll('form').forEach(function(form) {
            form.addEventListener('submit', function() {
                form.querySelectorAll('.localized-number').forEach(function(i) {
                    i.value = parseLocalizedToPlain(i.value);
                });
            });
        });

        // Toggle new plan row visibility
        const toggleBtn = document.getElementById('toggleNewPlanRow');
        const newRow = document.getElementById('newPlanRow');
        if (toggleBtn && newRow) {
            toggleBtn.addEventListener('click', function() {
                newRow.classList.toggle('d-none');
                toggleBtn.textContent = newRow.classList.contains('d-none') ? 'Dodaj novu stavku' : 'Sakrij novi red';
                if (!newRow.classList.contains('d-none')) {
                    // focus first input in new row
                    const first = newRow.querySelector('input, select, textarea');
                    if (first) first.focus();
                }
            });
        }
    });
</script>
@endsection