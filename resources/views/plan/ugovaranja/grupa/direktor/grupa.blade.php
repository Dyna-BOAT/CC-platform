<div class="grupaRadovaContainer">
    
    @php
        $today = \Carbon\Carbon::today();
        $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca)
            ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca)
            : null;
        $isDirector = auth()->user()->hasRole('direktor');
        $isTP = auth()->user()->hasRole('Rukovodilac službe tehnicke pripreme') || auth()->user()->hasRole('Referent tehnicke pripreme');;
    @endphp
    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <input type="text" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" hidden />
        <td rowspan="4" class="text-center align-middle">{{ $item->redni_broj_predmera }}</td>
        <td>
            <small>Grupa radova</small>
            <input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control form-control-sm" value="{{ $item->grupa_radova ?? '' }}">
        </td>
        <td>
            <small>Pozicija radova</small>
            <input type="text" name="items[{{ $index }}][pozicija_radova]" class="form-control form-control-sm" value="{{ $item->pozicija_radova ?? '' }}">
        </td>
        <td>
            <small>Opis radova / Lokacija na Objektu</small>
            <input type="text" name="items[{{ $index }}][opis_radova]" class="form-control form-control-sm" value="{{ $item->opis_radova ?? '' }}">
        </td>
        <!-- <td>
            <small>Nacin obračuna</small>
            <input type="text" name="items[{{ $index }}][vrsta_obracuna]" class="form-control form-control-sm" value="{{ $item->vrsta_obracuna ?? '' }}">
        </td> -->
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
            <small>Opis angažovanja</small>
            <input type="text" 
            name="items[{{ $index }}][vrsta_angazovanja]" 
            value="{{ $item->vrsta_angazovanja }}" 
            class="form-control form-control-sm"
            data-toggle="tooltip" data-placement="top" title="M Materijal, R Rad, MR Materijal i rad"
            >
        </td>
    </tr>
    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td>
            <small>Krajnji datum odobrenja</small>
            <input type="date" name="items[{{ $index }}][krajnji_datum_odobrenje_podizvodjaca]"
                value="{{ $item->krajnji_datum_odobrenje_podizvodjaca }}"
                class="form-control form-control-sm">
        </td>
        <td>
            <small>Početak izvođenja</small>
            <input type="date" name="items[{{ $index }}][pocetak_ir]" value="{{ $item->pocetak_ir }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Potpisivanje ugovora</small>
            <input type="date" name="items[{{ $index }}][potpisivanje_ugovora]" value="{{ $item->potpisivanje_ugovora }}" class="form-control form-control-sm">
        </td>
        <td colspan="2">
            <small>Dinamika plaćanja</small>
            <textarea name="items[{{ $index }}][dinamika_placanja]" class="form-control form-control-sm">{{ $item->dinamika_placanja ?? '' }}</textarea>
        </td>
        <td>
            <small>Vrednost radova</small>
            <input type="number" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova }}" class="form-control form-control-sm">
        </td>
    </tr>

    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td colspan="2">
            <small>Napomene</small>
            <textarea name="items[{{ $index }}][napomene]" class="form-control form-control-sm">{{ $item->napomene }}</textarea>
        </td>
        <td colspan="2">
            <small>Nominovani kooperanti:</small>
            <textarea name="items[{{ $index }}][nominovani_kooperanti]" class="form-control form-control-sm nominovani">{{ $item->nominovani_kooperanti }}</textarea>
        </td>
        <td colspan="2">
            <div class="mb-3">
                <label class="form-label">Dodaj nominovane kooperante:</label>
                <input type="text" class="form-control userSearch komitentSearch" placeholder="Unesi ime ili email." autocomplete="off" />
            </div>
        </td>
    </tr>

    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td colspan="6" class="text-center">
            <button type="button" class="btn btn-light btn-outline-secondary btn-sm">Lista Ponuda i Upita</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Odobrena Ponuda</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Analiza</button>
            <small>Verzija dinamike: {{ $item->verzija_dinamike_br ?? 'N/A' }}</small>
        </td>
    </tr>
</div>
<button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Posalji Upite</button>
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
                                            <textarea class="form-control" rows="4">Poštovani, šaljemo vam upit za dostavu ponude za radove iz grupe: {{ $item->grupa_radova }}. Molimo vas da nam dostavite vašu ponudu u što kraćem roku. Hvala unapred. Srdačan pozdrav, {{ $companyBrandName ?? 'Structura Concept' }}</textarea>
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
