@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div style="margin-left: 50px; margin-right:30px !important;">
    <h1 class="mb-4">Plan ugovaranja</h1>
    <div class="import-iz-dinamike" style="overflow:hidden;">
        <div class="mb-3">
        <p>Najveća verzija dinamike: {{ $maxVerzija }}</p>

        </div>
        <form action="{{ route('dinamika.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="project_id" value="{{ $project->id }}">
            <input type="hidden" name="tender_id" value="{{ optional($project->tender)->id }}">
            <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">
            <input type="hidden" name="verzija_br" value="{{ $maxVerzija }}">

            <div>

                <div class="mb-3" style="float:right">
                    <button type="submit" class="btn btn-sm btn-primary">Uvezi podatke</button>
                </div>
                <div class="mb-3" style="float:right">
                    <label for="file" class="btn btn-sm btn-warning">
                        Izaberi fajl Dinamiku izvođenja 📄(.xlsx, .xls, .csv)
                    </label>
                    <input type="file" name="file" id="file" style="display:none;">
                    <span id="fileName" class="ms-2 text-muted">Nije izabrano</span>

                    @error('file')
                    <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <input type="hidden" name="current_path" value="{{ url()->current() }}">
            </div>

            <!-- <input type="file" name="file" id="file" hidden> -->
            @error('file')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </form>
    </div>
    <form method="POST" action="{{ route('plan-ugovaranja.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="d-flex align-items-center mb-3">
            <div class="form-check btn ml-5" style="background-color: white; padding-left:30px;">
                <input type="checkbox" class="form-check-input" id="exportCheck" name="export" value="1">
                <label class="form-check-label" for="exportCheck">Preuzmi Excel</label>
            </div>
            <button type="submit" class="btn btn-warning ml-3">Sačuvaj</button>
        </div>


        <!-- Header tabela -->
        <table id="planUgovaranjaTable" class="table table-bordered" style="margin-bottom: 0px !important;">
            <tr>
                <td style="width: 150px; text-align:center;" rowspan="3">
                    <img src="{{ asset('images/SC_logo_dva_reda.jpg') }}" alt="Logo" style="max-width:120px;">
                    <input type="hidden" name="logo" value="{{ asset('images/SC_logo_crna_slova.png') }}">
                    <input type="hidden" name="project_name" value="{{ $project->name }}">
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                    <input type="hidden" name="verzija_br" value="{{ $maxVerzija }}">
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
        <div id="filtersContainer" class="">
            <div class="mb-3 d-flex gap-3">
                <!-- Pretraga po nazivu grupe radova: -->
                <div class="mb-3 col-md-6">
                    <label for="searchGrupaRadova" class="form-label"><b>Pretraga:</b></label>
                    <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova ili naziv komitenta...">
                </div>

                <!-- Filter po statusu -->
                <!-- <div class="mb-3 col-md-6">
                    <label for="searchSatus" class="form-label"><b>Status:</b></label> 
                     <select name="selectedStatus'" class="form-select" id="searchStatus">
                        <option value="">Svi</option>
                        <option value="nije_ugovoreno">Nije ugovoreno</option>
                        <option value="ugovoreno">Ugovoreno</option>
                        <option value="u_toku">U toku ugovaranja</option>
                    </select>
                </div> -->
            </div>
        </div>
        <div class="container mt-4">
            @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <button type="button" class="btn btn-sm btn-success" id="addRowBtn">+ Dodaj grupu radova</button> <button type="submit" class="btn btn-warning ml-3">Sačuvaj</button>
            <table class="table table-bordered align-middle mt-3">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">R.br.</th>
                        <th>Grupa radova</th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    @if(!$planUgovaranja->isEmpty())
                        @foreach($planUgovaranja as $plan)
                            @foreach ($plan as $index => $item) 
                            <div class="grupaRadovaContainer">
                                <tr 
                                @if($item && $item->parent_id) 
                                    class="parent card-row" 
                                @else 
                                    class="card-row" 
                                @endif 
                                 data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
                                    <input type="text" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" hidden />

                                    <td rowspan="4" class="text-center align-middle">{{ $item->id }}</td>
                                    <td>
                                        <small>Grupa radova</small>
                                        <input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control form-control-sm" value="{{ $item->grupa_radova ?? '' }}">
                                    </td>
                                    <td>
                                        <small>Vrsta obračuna</small>
                                        <input type="text" name="items[{{ $index }}][vrsta_obracuna]" class="form-control form-control-sm" value="{{ $item->vrsta_obracuna ?? '' }}">
                                    </td>
                                    <td>
                                        <small>Kooperant</small>
                                        <input type="text" name="items[{{ $index }}][kooperant]" class="form-control form-control-sm" value="{{ $item->kooperant ?? '' }}">
                                    </td>
                                    <td>
                                        <small>Status</small>
                                        <select name="items[{{ $index }}][status]" class="form-select">
                                            <option value="nije_ugovoreno" {{ $item->status == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                                            <option value="ugovoreno" {{ $item->status == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                                            <option value="u_toku_ugovaranja" {{ $item->status == 'u_toku_ugovaranja' ? 'selected' : '' }}>U toku ugovaranja</option>
                                        </select>
                                    </td>
                                    <td>
                                        <small>Predlog ugovaranja</small><br />
                                        @if($item->predlog_ugovaranja)
                                        <a href="#"
                                            class="google-file-link text-decoration-none fw-semibold mt-2"
                                            data-file-name="{{ $item->predlog_ugovaranja }}"
                                            data-bs-toggle="tooltip"
                                            title="{{ $item->predlog_ugovaranja }}">
                                            Pogledaj fajl
                                        </a><br />
                                        @endif
                                        <input type="file" name="items[{{ $index }}][predlog_ugovaranja]"
                                            data-bs-toggle="tooltip"
                                            title="Zamenite postojeći"
                                            class="form-control form-control-sm mt-2">
                                    </td>
                                    <td>
                                        <small>Vrsta angažovanja</small>
                                        <input type="text" name="items[{{ $index }}][vrsta_angazovanja]" value="{{ $item->vrsta_angazovanja }}" class="form-control form-control-sm">
                                    </td>
                                    </td>

                                </tr>

                                <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
                                    <td>
                                        <small>Krajnji datum odobrenja</small>
                                        @php
                                        $today = \Carbon\Carbon::today();
                                        $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca)
                                        ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca)
                                        : null;

                                        $isDirector = auth()->user()->hasRole('direktor'); // prilagodi prema svojoj logici
                                        @endphp
                                        <input type="date" name="items[{{ $index }}][krajnji_datum_odobrenje_podizvodjaca]"
                                            value="{{ $item->krajnji_datum_odobrenje_podizvodjaca }}"
                                            class="form-control form-control-sm">
                                    </td>
                                    <td>
                                        <small>Početak izvođenja</small>
                                        <input type="date" name="items[{{ $index }}][pocetak_ir]"
                                            value="{{ $item->pocetak_ir }}"
                                            class="form-control form-control-sm">
                                    </td>
                                    <td>
                                        <small>Potpisivanje ugovora</small>
                                        <input type="date" name="items[{{ $index }}][potpisivanje_ugovora]"
                                            value="{{ $item->potpisivanje_ugovora }}"
                                            class="form-control form-control-sm">
                                    </td>
                                    <td colspan="2">
                                        <small>Dinamika plaćanja</small>
                                        <textarea name="items[{{ $index }}][dinamika_placanja]"
                                            value="{{ $item->dinamika_placanja }}"
                                            class="form-control form-control-sm">{{ $item->dinamika_placanja ?? '' }}</textarea>
                                    </td>
                                    <td>
                                        <small>Vrednost radova</small>
                                        <input type="number" name="items[{{ $index }}][vrednost_radova]"
                                            value="{{ $item->vrednost_radova }}"
                                            class="form-control form-control-sm">
                                    </td>
                                </tr>

                                <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
                                    <td colspan="2">
                                        <small>Napomene</small>
                                        <textarea name="items[{{ $index }}][napomene]"
                                            value="{{ $item->napomene }}"
                                            class="form-control form-control-sm">{{ $item->napomene }}</textarea>
                                    </td>
                                    <td colspan="2">
                                        <small>Odobreni kooperanti:</small>
                                        <textarea name="items[{{ $index }}][nominovani_kooperanti]"
                                            value="{{ $item->nominovani_kooperanti }}"
                                            class="form-control form-control-sm nominovani"
                                            @if(
                                            ($isDirector) ||
                                            ($krajnjiDatum && $krajnjiDatum->gte($today))
                                        )
                                            disabled
                                        @endif
                                        >{{ $item->nominovani_kooperanti }}</textarea>
                                    </td>
                                    <td colspan="2">
                                        <div class="mb-3">
                                            <label class="form-label">Dodaj odobrene kooperante:</label>
                                            <input type="text"
                                                class="form-control userSearch komitentSearch"
                                                placeholder="Unesi ime ili email."
                                                autocomplete="off"
                                                @if(
                                                ($isDirector) ||
                                                ($krajnjiDatum && $krajnjiDatum->gte($today))
                                            )
                                            disabled
                                            @endif
                                            />
                                        </div>
                                    </td>

                                </tr>
                                <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
                                    <td colspan="6" class="text-center">
                                        <button type="button" class="btn btn-light btn-outline-secondary btn-sm">Lista Ponuda i Upita</button>
                                        <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Odobrena Ponuda</button>
                                        <button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Posalji Upite</button>
                                        <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Analiza</button>
                                        <small>Verzija dinamike: {{ $item->verzija_dinamike_br ?? 'N/A' }}</small>
                                    </td>
                                </tr>
                            </div>
                            <!-- Modali za ponude -->
                            <div class="modal fade" id="offerModal{{ $index }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-fullscreen">
                                    <div class="modal-content">
                                        <div class="modal-header bg-warning">
                                            <h5 class="modal-title">Ponude - Redni broj {{ $index + 1 }} - {{ $item->grupa_radova }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="row g-3">
                                                <div class="col-md-3">
                                                    <label>Vrsta obračuna</label>
                                                    <input type="text" class="form-control modalField" data-target="vrsta_obracuna" value="{{ $item->vrsta_obracuna }}">
                                                </div>
                                                <div class="col-md-3">
                                                    <label>Ponuda poslata</label>
                                                    <input type="date" class="form-control modalField" data-target="ponuda_poslata" value="{{ $item->ponuda_poslata }}">
                                                </div>
                                                <div class="col-md-3">
                                                    <label>Ponuda odbijena</label>
                                                    <input type="date" class="form-control modalField" data-target="ponuda_odbijena" value="{{ $item->ponuda_odbijena }}">
                                                </div>
                                                <div class="col-3">
                                                    <label>Evoluacija ponude</label>
                                                    <div class="evolContainer">
                                                        @php
                                                        $dates = json_decode($item->evoluacija_ponude) ?? [];
                                                        @endphp
                                                        @if(!empty($dates))
                                                        @foreach($dates as $d)
                                                        <div class="input-group mb-2">
                                                            <input type="date" class="form-control evol_input" value="{{ $d }}">
                                                            <button type="button" class="btn btn-success btn-sm addEvolDate">+</button>
                                                        </div>
                                                        @endforeach
                                                        @else
                                                        <div class="input-group mb-2">
                                                            <input type="date" class="form-control evol_input">
                                                            <button type="button" class="btn btn-success btn-sm addEvolDate">+</button>
                                                        </div>
                                                        @endif
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <label>Finalno prihvatanje ponude</label>
                                                    <input type="date" class="form-control modalField" data-target="finalno_prihvatanje_ponude" value="{{ $item->finalno_prihvatanje_ponude }}">
                                                </div>
                                                <div class="col-md-3">
                                                    <label>Vrednost radova</label>
                                                    <input type="integer" class="form-control modalField" data-target="vrednost_radova" value="{{ $item->vrednost_radova }}">
                                                </div>
                                                <div class="col-md-6">
                                                    <label>Dinamika plaćanja</label>
                                                    <input type="text" class="form-control modalField" data-target="dinamika_placanja" value="{{ $item->dinamika_placanja }}">
                                                </div>
                                                <div class="col-6">
                                                    <label>Napomene</label>
                                                    <textarea class="form-control modalField" data-target="napomene">{{ $item->napomene }}</textarea>
                                                </div>
                                                <div class="col-6">
                                                    <label>Nominovani podizvođači</label>
                                                    <textarea class="form-control modalField" data-target="nominovani_podizvodjaci">{{ $item->nominovani_podizvodjaci }}</textarea>
                                                </div>
                                                <div class="col-12">
                                                    <label>Tekst email upita kooperantima</label>
                                                    <textarea class="form-control" rows="4">Poštovani, šaljemo vam upit za dostavu ponude za radove iz grupe: {{ $item->grupa_radova }}. Molimo vas da nam dostavite vašu ponudu u što kraćem roku. Hvala unapred. Srdačan pozdrav, STRUCTURA CONCEPT d.o.o.</textarea>
                                                    <div class="mt-2 col-6">
                                                        <label>Dokumenti za upit</label>
                                                        upload vise dokumenata za slanje kooperantima

                                                        <div id="dokumentiContainer{{ $index }}">
                                                            @php $docs = json_decode($item->dokumenti_upit) ?? []; @endphp
                                                            @if(!empty($docs))
                                                            @foreach($docs as $d)
                                                            <div class="existing-doc input-group mb-2">
                                                                <a href="{{ asset($d) }}" target="_blank" class="form-control form-control-sm">{{ basename($d) }}</a>
                                                                <input type="hidden" name="items[{{ $index }}][existing_dokumenti][]" value="{{ $d }}">
                                                                <button type="button" class="btn btn-danger btn-sm removeExistingDoc">Ukloni</button>
                                                            </div>
                                                            @endforeach
                                                            @endif
                                                        </div>

                                                        <div id="newDocsWrapper{{ $index }}">
                                                            <div class="input-group mb-2">
                                                                <input type="file" name="items[{{ $index }}][dokumenti_upit][]" class="form-control form-control-sm">
                                                                <button type="button" class="btn btn-success btn-sm" id="addDocBtn{{ $index }}">+</button>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <script>
                                                        document.addEventListener('DOMContentLoaded', function() {
                                                            var addBtn = document.getElementById('addDocBtn{{ $index }}');
                                                            var wrapper = document.getElementById('newDocsWrapper{{ $index }}');
                                                            var existingContainer = document.getElementById('dokumentiContainer{{ $index }}');

                                                            if (addBtn) {
                                                                addBtn.addEventListener('click', function() {
                                                                    var div = document.createElement('div');
                                                                    div.className = 'input-group mb-2';
                                                                    div.innerHTML = '<input type="file" name="items[{{ $index }}][dokumenti_upit][]" class="form-control form-control-sm"> <button type="button" class="btn btn-danger btn-sm removeDocBtn">-</button>';
                                                                    wrapper.appendChild(div);
                                                                });
                                                            }

                                                            // remove newly added file input
                                                            wrapper.addEventListener('click', function(e) {
                                                                if (e.target.classList.contains('removeDocBtn')) {
                                                                    e.target.closest('.input-group').remove();
                                                                }
                                                            });

                                                            // remove existing document row (removes hidden input too)
                                                            if (existingContainer) {
                                                                existingContainer.addEventListener('click', function(e) {
                                                                    if (e.target.classList.contains('removeExistingDoc')) {
                                                                        e.target.closest('.existing-doc').remove();
                                                                    }
                                                                });
                                                            }
                                                        });
                                                    </script>
                                                </div>
                                                <button type="button" class="btn btn-primary btn-sm">Pošalji upite kooperantima</button>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary closeModal" data-bs-dismiss="modal">Zatvori</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        @endforeach
                    @endif
                    @if($planUgovaranja->isEmpty())
                    PLAN UGOVARANJA JE EMPTY
                    @include('plan.ugovaranja.row', ['index' => 0, 'item' => null])
                    @endif
                </tbody>
            </table>
        </div>
    </form>
</div>
<!-- Template za novi red -->
<template id="rowTemplate">
    <tr class="card-row">
        <td rowspan="3" class="text-center row-number">1</td>
        <td>
            <small>Grupa radova</small>
            <input type="text" name="items[][grupa_radova]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Vrsta obračuna</small>
            <input type="text" name="items[][vrsta_obracuna]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Kooperanti</small>
            <input type="text" name="items[[kooperanti]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Status</small>
            <select name="items[][status]" class="form-select form-select-sm">
                <option value="nije_ugovoreno" selected>Nije ugovoreno</option>
                <option value="ugovoreno">Ugovoreno</option>
                <option value="u_toku_ugovaranja">U toku</option>
            </select>
        </td>
        <td>
            <small>Predlog ugovaranja</small>
            <input type="file" name="items[][predlog_ugovaranja]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Vrsta angažovanja</small>
            <input type="text" name="items[][vrsta_angazovanja]" class="form-control form-control-sm">
        </td>
        <!-- <td rowspan="3" class="text-center row-number">
            <button type="button" class="btn btn-danger btn-outline-light btn-sm removeRow">Ukloni</button>
        </td> -->
    </tr>
    <tr class="card-row">
        <td>
            <small>Krajnji datum odobrenja</small>
            <input type="date" name="items[][krajnji_datum_odobrenje_podizvodjaca]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Početak radova</small>
            <input type="date" name="items[][pocetak_ir]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Potpisivanje ugovora</small>
            <input type="date" name="items[][potpisivanje_ugovora]" class="form-control form-control-sm">
        </td>
        <td colspan="2">
            <small>Dinamika plaćanja</small>
            <textarea name="items[][dinamika_placanja]" class="form-control form-control-sm"></textarea>
        </td>
        <td>
            <small>Vrednost radova</small>
            <input type="number" name="items[][vrednost_radova]" class="form-control form-control-sm">
        </td>
    </tr>
    <tr class="card-row">
        <td colspan="2">
            <small>Napomena</small>
            <input type="textarea" name="items[][napomena]" class="col-6 modal-field form-control form-control-sm">
        </td>
        <td colspan="5" class="text-center">
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openListModal">Lista Ponuda i Upita</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openInquiryModal" data-index="__INDEX__">Pošalji Upite</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openAnalysisModal">Analiza</button>

            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openApprovedModal" data-index="__INDEX__">Odobrena Ponuda</button>

        </td>
    </tr>
    <tr class="brake"></tr>
</template>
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
        background-color: #6fbeff5b;
        padding: 10px;
        /* border-radius: 5px; */
        margin-bottom: 5px;
    }

    #idPlanUgovaranjaTable {
        margin-bottom: 0px !important;
    }
</style>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(el => new bootstrap.Tooltip(el));
    });
    const fileInput = document.getElementById('file');
    const fileNameSpan = document.getElementById('fileName');
    fileInput.addEventListener('change', function() {
        const fileName = this.files[0] ? this.files[0].name : 'Nije izabrano';
        fileNameSpan.textContent = fileName;
    });
    fileInput.addEventListener('change', () => {
        const file = fileInput.files[0];
        if (file) {
            fileNameSpan.textContent = file.name;
        } else {
            fileNameSpan.textContent = 'Nije izabrano';
        }
    });
    document.addEventListener('DOMContentLoaded', function() {
        const tableBody = document.getElementById('tableBody');
        const addRowBtn = document.getElementById('addRowBtn');
        let rowIndex = {{ $planUgovaranja->count() }};
        console.log('Initial rowIndex:', rowIndex);

        // Dodavanje novog reda
        addRowBtn.addEventListener('click', function() {
            const template = document.querySelector('#rowTemplate');
            console.log('Initial nextIndex:', template);
            rowIndex++;
            const newRow = template.content.cloneNode(true);
            newRow.querySelectorAll('input, textarea, select').forEach(input => {
                if (input.name) {
                    input.name = input.name.replace('__INDEX__', rowIndex);
                }
            });
            const currentRow = tableBody.querySelector('tr.card-row:first-of-type');
            tableBody.insertBefore(newRow, currentRow);
            updateRowNumbers();
            console.log('Added new row with index:', rowIndex);
        });

        // Brisanje reda
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('removeRow')) {
                e.target.closest('tr').remove();
                updateRowNumbers();
            }
        });

        // Ažuriranje rednih brojeva
        function updateRowNumbers() {
            tableBody.querySelectorAll('tr').forEach((row, index) => {
                const rbCell = row.querySelector('.rb-cell');
                if (rbCell) rbCell.textContent = index + 1;
            });
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchGrupaRadova');
        const tableBody = document.getElementById('tableBody');

        searchInput.addEventListener('input', function() {
            const searchText = this.value.toLowerCase();
            tableBody.querySelectorAll('.card-row').forEach(row => {
                const grupa = row.dataset.grupa?.toLowerCase() || '';
                row.style.display = grupa.includes(searchText) ? '' : 'none';
            });
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchStatus');
        const tableBody = document.getElementById('tableBody');

        searchInput.addEventListener('change', function() {
            const searchText = this.value.toLowerCase();
            console.log(searchText);
            tableBody.querySelectorAll('.card-row').forEach(row => {
                const status = row.dataset.status?.toLowerCase() || row.querySelector(".status");
                row.style.display = status.includes(searchText) ? '' : 'none';
            });
        });
    });
    const csrfToken = "{{ csrf_token() }}";
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.google-file-link').forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();

                const fileName = this.dataset.fileName;
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

                const formData = new FormData();
                formData.append('fileName', fileName);

                fetch("/file-link", {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-CSRF-TOKEN': csrfToken
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            window.open(data.link, '_blank'); // otvori link u novom tabu
                        } else {
                            alert(data.message || 'Fajl nije pronađen.');
                        }
                    })
                    .catch(err => console.error(err));
            });
        });
    });
    document.addEventListener("DOMContentLoaded", function() {
        document.querySelectorAll("input.komitentSearch").forEach(input => {
            const results = document.createElement("ul");
            results.className = "list-group position-absolute mt-1 w-100";
            input.parentNode.style.position = "relative";
            input.parentNode.appendChild(results);

            const textArea = input.closest('td').querySelector("textarea.nominovani") ||
                input.closest('tr').querySelector("textarea.nominovani");

            const selectedUsersContainer = document.createElement("div");
            selectedUsersContainer.className = "mt-2 d-flex flex-wrap gap-2";
            input.parentNode.appendChild(selectedUsersContainer);

            let timeout = null;
            let selectedUsers = [];

            input.addEventListener("input", function() {
                const query = input.value.trim();
                clearTimeout(timeout);
                results.innerHTML = "";

                if (query.length < 2) return;

                timeout = setTimeout(() => {
                    fetch(`/partners/search?q=${encodeURIComponent(query)}`)
                        .then(res => res.json())
                        .then(data => {
                            results.innerHTML = "";

                            if (!data.length) {
                                results.innerHTML = `<li class="list-group-item">Nema rezultata</li>`;
                                return;
                            }

                            data.forEach(user => {
                                const li = document.createElement("li");
                                li.className = "list-group-item list-group-item-action";
                                li.textContent = user.naziv;
                                li.dataset.id = user.id;

                                li.addEventListener("click", () => {
                                    if (!selectedUsers.find(u => u.id === user.id)) {
                                        selectedUsers.push(user);

                                        // Dodaj u textarea sa zarezom
                                        let current = textArea.value.trim();
                                        if (current && !current.endsWith(',')) current += ', ';
                                        textArea.value = current + user.naziv;

                                        // Vizuelni tag sa dugmetom za uklanjanje
                                        const tag = document.createElement("span");
                                        tag.className = "badge bg-primary d-flex align-items-center gap-1";
                                        tag.style.padding = "0.5em 0.75em";
                                        tag.style.fontSize = "0.9em";

                                        const nameSpan = document.createElement("span");
                                        nameSpan.textContent = user.naziv;

                                        const removeBtn = document.createElement("button");
                                        removeBtn.type = "button";
                                        removeBtn.className = "btn-close btn-close-white btn-sm ms-1";
                                        removeBtn.style.fontSize = "0.6em";

                                        removeBtn.addEventListener("click", () => {
                                            selectedUsers = selectedUsers.filter(u => u.id !== user.id);
                                            tag.remove();
                                            // ukloni iz textarea
                                            textArea.value = selectedUsers.map(u => u.naziv).join(', ');
                                        });

                                        tag.appendChild(nameSpan);
                                        tag.appendChild(removeBtn);
                                        selectedUsersContainer.appendChild(tag);
                                    }

                                    input.value = "";
                                    results.innerHTML = "";
                                });

                                results.appendChild(li);
                            });
                        })
                        .catch(err => console.error("Greška:", err));
                }, 300);
            });
        });
    });
</script>
@endpush
@endsection