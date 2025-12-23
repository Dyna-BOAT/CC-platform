@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div style="margin-left: 50px; margin-right:30px !important;">
    <!-- <h1 class="mb-4">Plan ugovaranja</h1> -->
    <!-- Header tabela -->
    <table id="planUgovaranjaTable" class="table table-bordered" style="margin-bottom: 0px !important;">
        <tr>
            <td style="width: 150px; text-align:center;" rowspan="3">
                <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" style="width:220px;">
                <input type="hidden" name="logo" value="{{ asset('images/SC_logo_crna_slova.png') }}">
                <input type="hidden" name="project_name" value="{{ $project->name }}">
                <input type="hidden" name="project_id" value="{{ $project->id }}">
                <input type="hidden" name="verzija_br" value="{{ $maxVerzija }}">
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
    @include('plan.ugovaranja.filteri')
    <div class="mt-4" style="overflow:hidden">
        @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        <form method="POST" action="{{ route('plan-ugovaranja.store') }}" enctype="multipart/form-data">
            @csrf
            <!-- <div class="col-2 fixed-controls" style="float:left; padding-left:50px; padding-top:15px;"> -->
                <div class="container d-flex align-items-center mb-3">
                    <div class="form-check btn ml-5" style="background-color: white; padding-left:30px;">
                        <input type="checkbox" class="form-check-input" id="exportCheck" name="export" value="1">
                        <label class="form-check-label" for="exportCheck">Preuzmi Excel</label>
                    </div>
                    <button type="submit" class="btn btn-warning ml-3">Sačuvaj</button>
                </div>
                <!-- <button type="button" class="btn btn-sm btn-success" id="addRowBtn">+ Dodaj grupu radova</button> -->
            <!-- </div> -->
            <div class="col-12" style="float:left; padding-left:10px; padding-right:10px;">
                <table class="table table-bordered align-middle mt-3">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 50px;">R.br.</th>
                            <th style="width: 250px;">Grupa radova</th>
                            <th></th>
                            <th></th>
                            <th></th>
                            <th></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        @if(!$planUgovaranja->isEmpty())
                        @foreach ($planUgovaranja as $index => $item)
                        @include('plan.ugovaranja.grupa', ['item' => $item, 'index' => $index, 'odobrenaPonuda' => $odobrenaPonuda])
                        @endforeach
                        @endif
                        @if($planUgovaranja->isEmpty())
                        PLAN UGOVARANJA JE EMPTY
                        @include('plan.ugovaranja.rowTemplate', ['index' => 0, 'item' => null])
                        @endif
                    </tbody>
                </table>
            </div>
    </div>
    </form>
</div>
<!-- Template za novi red -->
<!-- @include('plan.ugovaranja.rowTemplate') -->
@include('includes.scrollTop')

<style>
    .brake {
        margin-top: 10px;
    }

    #templateRow {
        border: 2px solid #000;
    }

    .card-row td {
        border-top: 3px solid #dee2e6;
    }

    .card-row:first-child td {
        background-color: #f8f9fa;
    }

    .card-row:nth-of-type(4n) td {
        border-bottom: 10px solid darkgrey !important;
        padding-bottom: 10px;
    }

    .card-row small {
        font-size: 1rem;
    }

    #filtersContainer {
        background-color: lightgrey;
        padding: 10px;
        /* border-radius: 5px; */
        margin-bottom: 5px;
    }

    #idPlanUgovaranjaTable {
        margin-bottom: 0px !important;
    }
 .fixed-controls {
        position: fixed;
        top: 70%;
        right: 10px;                /* kao što je bilo “padding-left:50px” */
        transform: translateY(-50%);
        z-index: 1000;
        width: 300px;           /* ekvivalentno col-2 (2/12 kolona = 16.6667%) */
    }

</style>

@push('scripts')
<script>
$(function () {
  $('[data-toggle="tooltip"]').tooltip()
})
document.addEventListener('DOMContentLoaded', function() {
    const searchGrupa = document.getElementById('searchGrupaRadova');
    const searchKooperant = document.getElementById('searchKooperant'); // input za kooperanta
    const searchStatus = document.getElementById('searchStatus');
    const tableBody = document.getElementById('tableBody');

    function filterContainers() {
        const grupaText = searchGrupa ? searchGrupa.value.toLowerCase() : '';
        const kooperantText = searchKooperant ? searchKooperant.value.toLowerCase() : '';
        const statusText = searchStatus ? searchStatus.value.toLowerCase() : '';

        tableBody.querySelectorAll('.grupaRadovaContainer').forEach(container => {
            // uzimamo podatke iz prvog reda
            const firstRow = container.querySelector('.card-row');
            if (!firstRow) return;

            const rowGrupa = (firstRow.dataset.grupa || '').toLowerCase();
            const rowKooperant = (firstRow.dataset.kooperant || '').toLowerCase();
            const rowStatus = (firstRow.dataset.status || '').toLowerCase();

            const matchesGrupa = grupaText === '' || rowGrupa.includes(grupaText);
            const matchesKooperant = kooperantText === '' || rowKooperant.includes(kooperantText);
            const matchesStatus = statusText === '' || rowStatus.includes(statusText);

            container.style.display = (matchesGrupa && matchesKooperant && matchesStatus) ? '' : 'none';
        });
    }

    if(searchGrupa) searchGrupa.addEventListener('input', filterContainers);
    if(searchKooperant) searchKooperant.addEventListener('input', filterContainers);
    if(searchStatus) searchStatus.addEventListener('change', filterContainers);
});
</script>
@include('includes.scripts.komitentSearch')
@endpush
@endsection