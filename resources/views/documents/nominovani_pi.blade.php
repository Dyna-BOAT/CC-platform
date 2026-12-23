@extends('layouts.app')

@include('layouts.navigation')
@section('content')
<div class="container">
    <h1 class="mb-4">Lista podizvođača</h1>
    <form method="POST" action="{{ route('izabrani-izvodjaci.export') }}">
        @csrf
        <td>
            <div class="form-check btn ml-5" style="background-color: white; padding-left:30px;">
                <input type="checkbox" class="form-check-input" id="exportCheck" name="export" value="1">
                <label class="form-check-label" for="exportCheck">
                    Preuzmi Excel
                </label>
            </div>
        </td>
        <td><button type="submit" class="btn btn-warning mt-3 mb-3">Sačuvaj</button></td>
        <table class="table table-bordered">
            <tr>
                <td style="width: 150px; text-align:center;" rowspan="3">
                    <img src="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}" alt="{{ $companyBrandName ?? 'Logo' }}" style="max-width:140px;max-height:72px;object-fit:contain;">
                    <input type="hidden" name="logo" value="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}">
                </td>
                <td><strong>{{ $companyBrandName ?? 'Structura Concept' }}</strong></td>
            </tr>
            <tr>
                <td><strong>LISTA PODIZVOĐAČA</strong></td>
            </tr>
            <tr>
                <td><strong>PROJEKAT: REKONSTRUKCIJA, OTP BEOGRAD</strong></td>
                <input type="text" id="tip_projekta" name="user_id" value="{{ auth()->id() }}" hidden>
                <input type="text" id="tip_projekta" name="project_id" value="" hidden>
                <input type="text" id="tip_projekta" name="tip_projekta" hidden>
                <input type="text" id="naziv_projekta" name="naziv_projekta" hidden>
            </tr>
        </table>
        <table class="table table-bordered" id="dynamicGrid">
            <thead>
                <tr style="background-color:#9acd32; color:#000;">
                    <th style="width:50px;">+</th>
                    <th>R. Br.</th>
                    <th>OPIS (VRSTA RADOVA)</th>
                    <th>NAZIV FIRME</th>
                    <th style="width:50px;">−</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <button type="button" class="btn btn-sm btn-success addRow">+</button>
                    </td>
                    <td>
                        <input type="text" name="items[0][rednibroj]" class="form-control" placeholder="Redni broj">
                    </td>
                    <td>
                        <input type="text" name="items[0][name]" class="form-control" placeholder="Opis radova">
                    </td>
                    <td>
                        <input type="text" name="items[0][company]" class="form-control company-input" placeholder="Naziv firme">
                    </td>
                    <td>
                        <button type="button" class="btn btn-sm btn-danger removeRow">−</button>
                    </td>
                </tr>
            </tbody>
        </table>

        <button type="submit" class="btn btn-warning mt-3">Sačuvaj</button>
    </form>
</div>

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const partneri = @json($partneri); // lista partnera iz backend-a
        let rowIndex = 1;
        const table = document.getElementById('dynamicGrid');

        // Funkcija za autocomplete
        function setupAutocomplete(input) {
            input.addEventListener('input', function() {
                closeAllLists();
                const val = this.value.toLowerCase();
                if (!val) return false;

                const list = document.createElement('div');
                list.setAttribute('class', 'autocomplete-items');
                this.parentNode.appendChild(list);

                partneri.forEach(p => {
                    const naziv = typeof p === 'string' ? p : p.name ?? '';
                    if (naziv.toLowerCase().includes(val)) {
                        const item = document.createElement('div');
                        item.innerHTML = "<strong>" + naziv.substr(0, val.length) + "</strong>" + naziv.substr(val.length);
                        item.addEventListener('click', function() {
                            input.value = naziv;
                            closeAllLists();
                        });
                        list.appendChild(item);
                    }
                });

                function closeAllLists() {
                    const items = document.querySelectorAll('.autocomplete-items');
                    items.forEach(el => el.parentNode && el.parentNode.removeChild(el));
                }

                document.addEventListener('click', function(e) {
                    if (e.target !== input) closeAllLists();
                });
            });
        }

        // Pokreni autocomplete za prvi red
        const firstInput = document.querySelector('input[name*="[company]"]');
        if (firstInput) setupAutocomplete(firstInput);

        // Dodavanje i uklanjanje redova
        table.addEventListener('click', function(e) {
            const target = e.target;

            // Dodavanje novog reda
            if (target.classList.contains('addRow')) {
                const currentRow = target.closest('tr');
                const newRow = currentRow.cloneNode(true);

                // Reset input vrednosti i update name atributa
                newRow.querySelectorAll('input').forEach(input => {
                    const name = input.getAttribute('name');
                    const newName = name.replace(/\d+/, rowIndex);
                    input.setAttribute('name', newName);
                    input.value = '';
                });

                table.querySelector('tbody').appendChild(newRow);

                // Postavi autocomplete za novi red
                const newInput = newRow.querySelector('input[name*="[company]"]');
                if (newInput) setupAutocomplete(newInput);

                rowIndex++;
            }

            // Uklanjanje reda
            if (target.classList.contains('removeRow')) {
                const tbody = table.querySelector('tbody');
                if (tbody.rows.length > 1) {
                    target.closest('tr').remove();
                }
            }
        });
    });
</script>
<style>
    .autocomplete-items {
        position: absolute;
        border: 1px solid #d4d4d4;
        border-bottom: none;
        border-top: none;
        z-index: 99;
        top: 100%;
        left: 0;
        right: 0;
        max-height: 150px;
        overflow-y: auto;
        background: #fff;
    }

    .autocomplete-items div {
        padding: 10px;
        cursor: pointer;
    }

    .autocomplete-items div:hover {
        background-color: #e9e9e9;
    }
</style>
@endpush
@endsection