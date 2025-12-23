@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div style="margin-left:50px; margin-right:30px;">
    <!-- Header tabele -->
    <table id="planUgovaranjaTable" class="table table-bordered" style="margin-bottom:0px;">
        <tr>
            <td style="width:150px; text-align:center;" rowspan="3">
                <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" style="width:220px;">
            </td>
            <td>STRUCTURA CONCEPT d.o.o. Beograd</td>
        </tr>
        <tr>
            <td>PLAN UGOVARANJA</td>
        </tr>
        <tr>
            <td>PROJEKAT: <strong>{{ $project->name }}</strong></td>
        </tr>
    </table>

    <!-- Filter -->
    <div id="filtersContainer" class="col-12 mb-3">
        <div class="d-flex gap-3">
            <div class="col-md-4">
                <label for="searchGrupaRadova" class="form-label"><b>Pretraga po grupi ili kooperantu:</b></label>
                <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova ili kooperanta...">
            </div>
            <div class="col-md-3">
                <label for="searchStatus" class="form-label"><b>Status:</b></label>
                <select id="searchStatus" class="form-select">
                    <option value="">Svi</option>
                    <option value="nije_ugovoreno">Nije ugovoreno</option>
                    <option value="ugovoreno">Ugovoreno</option>
                    <option value="u_toku_ugovaranja">U toku ugovaranja</option>
                </select>
            </div>
        </div>
    </div>

    <div class="mt-4" style="overflow:hidden">
        <form method="POST" action="{{ route('plan-ugovaranja.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="container d-flex align-items-center mb-3">
                <div class="form-check btn ml-5" style="background-color: white; padding-left:30px;">
                    <input type="checkbox" class="form-check-input" id="exportCheck" name="export" value="1">
                    <label class="form-check-label" for="exportCheck">Preuzmi Excel</label>
                </div>
                <button type="submit" class="btn btn-warning ml-3">Sačuvaj</button>
            </div>

            <div class="col-12" style="float:left; padding-left:10px; padding-right:10px;">
                <table class="table table-bordered align-middle mt-3">
                    <thead class="table-light">
                        <tr>
                            <th>R.br.</th>
                            <th>Grupa radova</th>
                            <th>Vrsta radova</th>
                            <th>Pozicija radova</th>
                            <th>Opis radova</th>
                            <th>Status</th>
                            <th>Kooperant</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        @foreach($planUgovaranja as $index => $item)
                        <div class="grupaRadovaContainer" data-id="{{ $item->id }}">
                            <!-- PRVI TR u grupi -->
                            <tr class="card-row"
                                data-grupa="{{ Str::lower($item->grupaRadova->naziv ?? '') }}"
                                data-kooperant="{{ Str::lower($item->kooperant ?? '') }}"
                                data-status="{{ Str::lower($item->status) }}"
                            >
                                <td rowspan="4">{{ $item->id }}</td>
                                <td><input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control form-control-sm" value="{{ $item->grupaRadova->naziv ?? '' }}"></td>
                                <td><input type="text" name="items[{{ $index }}][vrsta_radova]" class="form-control form-control-sm" value="{{ $item->vrstaRadova->naziv ?? '' }}"></td>
                                <td><input type="text" name="items[{{ $index }}][pozicija_radova]" class="form-control form-control-sm" value="{{ $item->pozicijaRadova->naziv ?? '' }}"></td>
                                <td><input type="text" name="items[{{ $index }}][opis_radova]" class="form-control form-control-sm" value="{{ $item->opis_radova ?? '' }}"></td>
                                <td>
                                    <select name="items[{{ $index }}][status]" class="form-select">
                                        <option value="nije_ugovoreno" {{ $item->status == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                                        <option value="ugovoreno" {{ $item->status == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                                        <option value="u_toku_ugovaranja" {{ $item->status == 'u_toku_ugovaranja' ? 'selected' : '' }}>U toku ugovaranja</option>
                                    </select>
                                </td>
                                <td><input type="text" name="items[{{ $index }}][kooperant]" class="form-control nominovaniKooperantSearch" value="{{ $item->kooperant ?? '' }}" data-plan-id="{{ $item->id }}"></td>
                            </tr>

                            <!-- DODATNI TR unutar grupe (krajnji datum, vrednost, ugovor, napomene...) -->
                            @include('plan.ugovaranja.grupa', ['item' => $item, 'index' => $index, 'odobrenaPonuda' => $odobrenaPonuda])
                        </div>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tableBody = document.getElementById('tableBody');
    const searchInput = document.getElementById('searchGrupaRadova');
    const statusSelect = document.getElementById('searchStatus');

    function filterRows() {
        const text = searchInput.value.toLowerCase();
        const status = statusSelect.value.toLowerCase();

        tableBody.querySelectorAll('.grupaRadovaContainer').forEach(container => {
            let matchText = false;
            container.querySelectorAll('.card-row').forEach(row => {
                const grupa = row.dataset.grupa ?? '';
                const kooperant = row.dataset.kooperant ?? '';
                if(grupa.includes(text) || kooperant.includes(text)) matchText = true;
            });

            let matchStatus = false;
            container.querySelectorAll('.card-row').forEach(row => {
                const rowStatus = row.dataset.status ?? '';
                if(!status || rowStatus.includes(status)) matchStatus = true;
            });

            container.style.display = (matchText && matchStatus) ? '' : 'none';
        });
    }

    searchInput.addEventListener('input', filterRows);
    statusSelect.addEventListener('change', filterRows);
});
</script>

@include('includes.scripts.fileInput')
@include('includes.scripts.dynamicRows')
@include('includes.scripts.searchFilter')
@include('includes.scripts.googleFileLink')
@include('includes.scripts.komitentSearch')

@endsection
