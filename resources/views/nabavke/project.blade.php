@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="" style="background-color:#f8f9fa">
    <h2>Plan nabavke materijala</h2>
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
        <div class="tab-pane fade show active" id="osnovno" role="tabpanel" aria-labelledby="tab-osnovno">

            <div class="mb-3">
                <a href="{{ route('plan-nabavka.template.download', $projectId) }}" class="btn btn-sm btn-outline-dark">
                    Preuzmi šablon za import (Excel)
                </a>

                <form action="{{ route('plan-nabavka.import', $projectId) }}" method="POST" enctype="multipart/form-data" class="d-inline-block ms-2">
                    @csrf
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control form-control-sm d-inline-block" style="width:280px;">
                    <button class="btn btn-sm btn-outline-success">Uvezi</button>
                </form>
            </div>

            <form method="POST" action="{{ route('plan_nabavkas.update', $projectId) }}">
                @csrf
                @method('PUT')
                <div class="table-scroll-wrapper w-100">
                    <table class="table table-bordered table-striped mb-0">
            <thead>
                <tr>
                    <th>Pozicija</th>
                    <th>Naziv materijala</th>
                    <th>Opis</th>
                    <th>Jedinica mere</th>
                    <th>Proverene količine</th>
                    <th>Partner</th>
                    <th>Poručeno</th>
                    <th>Planirano</th>
                    <th>Status</th>
                    <th>Aktuelno</th>
                    <th>Datum izrade</th>
                    <th>Cena/Jed.</th>
                    <th>Bez PDV</th>
                    <th>Valuta</th>
                    <th>Plaćeno</th>
                    <th>Ostalo za uplatu</th>
                </tr>
            </thead>
            <tbody>
                @foreach($plans as $plan)
                <tr>
                    <td>
                        <input type="number" name="plans[{{ $plan->id }}][pozicija_predmera]" value="{{ $plan->pozicija_predmera }}" class="form-control">
                    </td>
                    <td>
                        <input type="text" name="plans[{{ $plan->id }}][naziv_materijala]" value="{{ $plan->naziv_materijala }}" class="form-control">
                    </td>
                    <td>
                        <input type="text" name="plans[{{ $plan->id }}][opis_materijala]" value="{{ $plan->opis_materijala }}" class="form-control">
                    </td>
                    <td>
                        <input type="text" name="plans[{{ $plan->id }}][jedinica_mere]" value="{{ $plan->jedinica_mere }}" class="form-control">
                    </td>
                    <td>
                        <input type="number" step="0.01" name="plans[{{ $plan->id }}][proverene_kolicine]" value="{{ $plan->proverene_kolicine }}" class="form-control">
                    </td>
                    <td>
                        <select name="plans[{{ $plan->id }}][poslovni_partner_id]" class="form-control">
                            @foreach(\App\Models\PoslovniPartner::all() as $partner)
                            <option value="{{ $partner->id }}" {{ $plan->poslovni_partner_id == $partner->id ? 'selected' : '' }}>
                                {{ $partner->name }}
                            </option>
                            @endforeach
                        </select>
                    </td>
                    <td><input type="number" step="0.01" name="plans[{{ $plan->id }}][poruceno]" value="{{ $plan->poruceno }}" class="form-control"></td>
                    <td><input type="number" step="0.01" name="plans[{{ $plan->id }}][planirano]" value="{{ $plan->planirano }}" class="form-control"></td>
                    <td>
                        <select name="plans[{{ $plan->id }}][status]" class="form-control">
                            @foreach(['Poruceno','Planirano','Isporuceno','Otkazano'] as $status)
                            <option value="{{ $status }}" {{ $plan->status == $status ? 'selected' : '' }}>{{ $status }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <input type="checkbox" name="plans[{{ $plan->id }}][aktuelno]" value="1" {{ $plan->aktuelno ? 'checked' : '' }}>
                    </td>
                    <td><input type="date" name="plans[{{ $plan->id }}][datum_izrade]" value="{{ $plan->datum_izrade }}" class="form-control"></td>
                    <td><input type="number" step="0.01" name="plans[{{ $plan->id }}][jedinica_cena]" value="{{ $plan->jedinica_cena }}" class="form-control"></td>
                    <td>
                        <input type="checkbox" name="plans[{{ $plan->id }}][bez_pdv]" value="1" {{ $plan->bez_pdv ? 'checked' : '' }}>
                    </td>
                    <td><input type="text" name="plans[{{ $plan->id }}][valuta]" value="{{ $plan->valuta }}" class="form-control"></td>
                    <td><input type="number" step="0.01" name="plans[{{ $plan->id }}][placeno]" value="{{ $plan->placeno }}" class="form-control"></td>
                    <td><input type="number" step="0.01" name="plans[{{ $plan->id }}][ostalo_za_uplatu]" value="{{ $plan->ostalo_za_uplatu }}" class="form-control"></td>
                </tr>
                @endforeach
                <tr class="table-success">
                    <td><input type="number" name="new[pozicija_predmera]" class="form-control"></td>
                    <td><input type="text" name="new[naziv_materijala]" class="form-control"></td>
                    <td><input type="text" name="new[opis_materijala]" class="form-control"></td>
                    <td><input type="text" name="new[jedinica_mere]" class="form-control"></td>
                    <td><input type="number" step="0.01" name="new[proverene_kolicine]" class="form-control"></td>

                    <td>
                        <select name="new[poslovni_partner_id]" class="form-control">
                            <option value="">-- Odaberi --</option>
                            @foreach(\App\Models\PoslovniPartner::all() as $partner)
                            <option value="{{ $partner->id }}">{{ $partner->name }}</option>
                            @endforeach
                        </select>
                    </td>

                    <td><input type="number" step="0.01" name="new[poruceno]" class="form-control"></td>
                    <td><input type="number" step="0.01" name="new[planirano]" class="form-control"></td>

                    <td>
                        <select name="new[status]" class="form-control">
                            <option value="">--</option>
                            @foreach(['Poruceno','Planirano','Isporuceno','Otkazano'] as $status)
                            <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                    </td>

                    <td><input type="checkbox" name="new[aktuelno]" value="1" checked></td>
                    <td><input type="date" name="new[datum_izrade]" class="form-control"></td>
                    <td><input type="number" step="0.01" name="new[jedinica_cena]" class="form-control"></td>
                    <td><input type="checkbox" name="new[bez_pdv]" value="1"></td>
                    <td><input type="text" name="new[valuta]" class="form-control"></td>
                    <td><input type="number" step="0.01" name="new[placeno]" class="form-control"></td>
                    <td><input type="number" step="0.01" name="new[ostalo_za_uplatu]" class="form-control"></td>
                </tr>
                    </tbody>
                    </table>
                </div>
                <button type="submit" class="btn btn-warning btn-outline-dark mt-3">Sačuvaj izmene</button>
            </form>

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
td{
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
    left: 150px; /* mora = širina prve kolone */
    z-index: 6;
    background: #fff;
}

/* header preko body */
.table thead th:nth-child(1),
.table thead th:nth-child(2) {
    z-index: 7;
}

.table-wrapper {
    max-height: calc(100vh - 220px); /* da ostane u ekranu */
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
td, th {
    min-width: 150px;
    white-space: nowrap;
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
@endsection