@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div style="margin-left: 50px; margin-right:30px !important;">
    <p class="mb-4">Plan ugovaranja</p>

    <form method="POST" action="{{ route('plan-ugovaranja.store') }}">
        @csrf
        <div class="d-flex align-items-center mb-3">
            <div class="form-check btn ml-5" style="background-color: white; padding-left:30px;">
                <input type="checkbox" class="form-check-input" id="exportCheck" name="export" value="1">
                <label class="form-check-label" for="exportCheck">
                    Preuzmi Excel
                </label>
            </div>
            <button type="submit" class="btn btn-warning ml-3">Sačuvaj</button>
        </div>

        <table class="table table-bordered">
            <tr>
                <td style="width: 150px; text-align:center;" rowspan="3">
                    <img src="{{ asset('images/SC_logo_dva_reda.jpg') }}" alt="Logo" style="max-width:120px;">
                    <input type="hidden" name="logo" value="{{ asset('images/SC_logo_crna_slova.png') }}">
                    <input type="hidden" name="project_name" value="{{ $project->name }}">
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                </td>
                <td><strong>STRUCTURA CONCEPT d.o.o. Beograd</strong></td>
            </tr>
            <tr>
                <td><strong>PLAN UGOVARANJA</strong></td>
            </tr>
            <tr>
                <td><strong>PROJEKAT: {{ $project->name }}</strong></td>
            </tr>
        </table>

        <table class="table table-bordered" id="dynamicGrid">
            <thead>
                <tr style="background-color:#9acd32; color:#000;">
                    <th style="width:50px;">+</th>
                    <th class="col-lg-3">Grupa Radova</th>
                    <th>Status ugovaranja</th>
                    <th>Naziv kooperanta</th>
                    <th>Razlog odbijanja ponude</th>
                    <th>Potpisivanje<br>ugovora</th>
                    <th>Početak<br>izvođenja radova</th>
                    <th>Krajnji datum za<br>odobrenje podizvođača</th>
                    <th style="width:50px;">−</th>
                </tr>
            </thead>

            <tbody>
                @if($planUgovaranja->isEmpty())
                <tr>
                    <td><button type="button" class="btn btn-sm btn-success addRow">+</button></td>
                    <td><input type="text" name="items[0][grupa_radova]" class="form-control"></td>
                    <td>
                        <select name="items[0][status]" class="form-select">
                            <option value="nije_ugovoreno" selected>Nije ugovoreno</option>
                            <option value="ugovoreno">Ugovoreno</option>
                            <option value="u_toku">U toku ugovaranja</option>
                        </select>
                    </td>
                    <td><input type="text" name="items[0][kooperant]" class="form-control"></td>
                    <td><input type="text" name="items[0][razlog_odbijanja_ponude]" class="form-control"></td>
                    <td><input type="date" name="items[0][potpisivanje_ugovora]" class="form-control"></td>
                    <td><input type="date" name="items[0][pocetak_ir]" class="form-control"></td>
                    <td><input type="date" name="items[0][krajnji_datum_odobrenje_podizvodjaca]" class="form-control"></td>
                    <td><button type="button" class="btn btn-sm btn-danger removeRow">−</button></td>

                    <input type="hidden" name="items[0][user_id]" value="{{ auth()->id() }}">
                    <input type="hidden" name="items[0][project_id]" value="{{ $project->id }}">
                    <input type="hidden" name="items[0][plan_id]" value="">
                </tr>
                @else
                @foreach ($planUgovaranja as $index => $item)
                <tr>
                    <td><button type="button" class="btn btn-sm btn-success addRow">+</button></td>
                    <td>
                        <input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control" value="{{ $item->grupa_radova }}">
                    </td>
                    <td>
                        <select name="items[{{ $index }}][status]" class="form-select">
                            <option value="nije_ugovoreno" {{ $item->status == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                            <option value="ugovoreno" {{ $item->status == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                            <option value="u_toku" {{ $item->status == 'u_toku' ? 'selected' : '' }}>U toku ugovaranja</option>
                        </select>
                    </td>
                    <td><input type="text" name="items[{{ $index }}][kooperant]" class="form-control" value="{{ $item->kooperant }}"></td>
                    <td><input type="text" name="items[{{ $index }}][razlog_odbijanja_ponude]" class="form-control" value="{{ $item->razlog_odbijanja_ponude }}"></td>
                    <td><input type="date" name="items[{{ $index }}][potpisivanje_ugovora]" class="form-control" value="{{ $item->potpisivanje_ugovora }}"></td>
                    <td><input type="date" name="items[{{ $index }}][pocetak_ir]" class="form-control" value="{{ $item->pocetak_ir }}"></td>
                    <td><input type="date" name="items[{{ $index }}][krajnji_datum_odobrenje_podizvodjaca]" class="form-control" value="{{ $item->krajnji_datum_odobrenje_podizvodjaca }}"></td>
                    <td><button type="button" class="btn btn-sm btn-danger removeRow">−</button></td>

                    <input type="hidden" name="items[{{ $index }}][user_id]" value="{{ auth()->id() }}">
                    <input type="hidden" name="items[{{ $index }}][project_id]" value="{{ $project->id }}">
                    <input type="hidden" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}">
                </tr>
                @endforeach
                @endif
            </tbody>
        </table>

        <button type="submit" class="btn btn-warning mt-3">Sačuvaj</button>
    </form>
</div>

@push('scripts')
<script>
    $(document).ready(function() {
        var table = $('#planUgovaranjaTable').DataTable();

        $('#searchGrupaRadova').on('keyup', function() {
            console.log(this.value)
            table.column(2).search(this.value).draw();
        });
    });
    document.addEventListener("DOMContentLoaded", function() {
        let rowIndex = {
            {
                count($planUgovaranja)
            }
        };
        const tableBody = document.querySelector('#dynamicGrid tbody');

        tableBody.addEventListener('click', function(e) {
            const target = e.target;

            // Dodaj red
            if (target.classList.contains('addRow')) {
                const currentRow = target.closest('tr');
                const newRow = currentRow.cloneNode(true);

                newRow.querySelectorAll('input, select').forEach(input => {
                    const name = input.getAttribute('name');
                    const newName = name.replace(/\[\d+\]/, `[${rowIndex}]`);
                    input.setAttribute('name', newName);

                    // Očisti vrednosti
                    if (input.tagName === 'INPUT') input.value = '';
                    if (input.tagName === 'SELECT') input.selectedIndex = 0;
                });

                tableBody.appendChild(newRow);
                rowIndex++;
            }

            // Ukloni red
            if (target.classList.contains('removeRow')) {
                const rows = tableBody.querySelectorAll('tr');
                if (rows.length > 1) {
                    target.closest('tr').remove();
                }
            }
        });
    });
</script>
@endpush
@endsection