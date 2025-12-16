    @php
    $today = \Carbon\Carbon::today();
    $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca)
    ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca)
    : null;
    $isDirector = auth()->user()->hasRole('Direktor');
    $isTP = auth()->user()->hasRole('Rukovodilac službe tehnicke pripreme') || auth()->user()->hasRole('Referent tehnicke pripreme');;
    @endphp
    <div class="grupaRadovaContainer">

        @php
        $today = \Carbon\Carbon::today();
        $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca)
        ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca)
        : null;
        $isDirector = auth()->user()->hasRole('direktor');
        $isTP = auth()->user()->hasRole('Rukovodilac službe tehnicke pripreme') || auth()->user()->hasRole('Referent tehnicke pripreme');
        @endphp

        <style>
            .card-row {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                /* razmak između "ćelija" */
            }

            .td-item {
                flex: 0 0 150px;
                /* fiksna širina 150px */
                box-sizing: border-box;
                margin-bottom: 10px;
            }

            .flex-full {
                flex: 1 1 100%;
                /* zauzima ceo red */
            }
        </style>

        <div class="grupaRadovaContainer">

            <div class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
                <input type="hidden" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" />

                <div class="td-item text-center align-middle">
                    {{ $item->redni_broj_predmera }}
                </div>

                <div class="td-item">
                    <small>Grupa radova</small>
                    <input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control form-control-sm" value="{{ $item->grupa_radova ?? '' }}">
                </div>

                <div class="td-item">
                    <small>Nacin obračuna</small>
                    <input type="text" name="items[{{ $index }}][vrsta_obracuna]" class="form-control form-control-sm" value="{{ $item->vrsta_obracuna ?? '' }}">
                </div>

                <div class="td-item">
                    <small>Kooperant</small>
                    <input type="text" name="items[{{ $index }}][kooperant]" class="form-control form-control-sm" value="{{ $item->kooperant ?? '' }}">
                </div>

                <div class="td-item">
                    <small>Status</small>
                    <select name="items[{{ $index }}][status]" class="form-select">
                        <option value="nije_ugovoreno" {{ $item->status == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                        <option value="ugovoreno" {{ $item->status == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                        <option value="u_toku_ugovaranja" {{ $item->status == 'u_toku_ugovaranja' ? 'selected' : '' }}>U toku ugovaranja</option>
                    </select>
                </div>

                <div class="td-item">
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
                </div>

                <div class="td-item">
                    <small>Opis angažovanja</small>
                    <input type="text"
                        name="items[{{ $index }}][vrsta_angazovanja]"
                        value="{{ $item->vrsta_angazovanja }}"
                        class="form-control form-control-sm"
                        data-toggle="tooltip" data-placement="top" title="M Materijal, R Rad, MR Materijal i rad">
                </div>

                <div class="td-item">
                    <small>Krajnji datum odobrenja</small>
                    <input type="date" name="items[{{ $index }}][krajnji_datum_odobrenje_podizvodjaca]"
                        value="{{ $item->krajnji_datum_odobrenje_podizvodjaca }}"
                        class="form-control form-control-sm">
                </div>

                <div class="td-item">
                    <small>Početak izvođenja</small>
                    <input type="date" name="items[{{ $index }}][pocetak_ir]" value="{{ $item->pocetak_ir }}" class="form-control form-control-sm">
                </div>

                <div class="td-item">
                    <small>Potpisivanje ugovora</small>
                    <input type="date" name="items[{{ $index }}][potpisivanje_ugovora]" value="{{ $item->potpisivanje_ugovora }}" class="form-control form-control-sm">
                </div>
                <div class="td-item">
                    <small>Ugovor</small><br />
                    @if($item->ugovor)
                    <a href="#"
                        class="google-file-link text-decoration-none fw-semibold mt-2"
                        data-file-name="{{ $item->ugovor }}"
                        data-bs-toggle="tooltip"
                        title="{{ $item->ugovor }}">
                        Pogledaj fajl
                    </a><br />
                    @endif
                    <input type="file" name="items[{{ $index }}][ugovor]"
                        data-bs-toggle="tooltip"
                        title="Zamenite postojeći"
                        class="form-control form-control-sm mt-2">
                </div>

                <div class="td-item">
                    <small>Vrednost radova</small>
                    <input type="number" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova }}" class="form-control form-control-sm">
                </div>

                <div class="td-item">
                    <small>Napomene</small>
                    <textarea name="items[{{ $index }}][napomene]" class="form-control form-control-sm">{{ $item->napomene }}</textarea>
                </div>

                <div class="td-item">
                    <small>Nominovani kooperanti:</small>
                    <textarea name="items[{{ $index }}][nominovani_kooperanti]" class="form-control form-control-sm nominovani">{{ $item->nominovani_kooperanti }}</textarea>
                </div>

                <div class="td-item">
                    <label class="form-label">Dodaj nominovane kooperante:</label>
                    <input type="text" class="form-control userSearch komitentSearch" placeholder="Unesi ime ili email." autocomplete="off" />
                </div>

                <div class="td-item flex-full text-center">
                    <button type="button" class="btn btn-light btn-outline-secondary btn-sm">Lista Ponuda i Upita</button>
                    <button type="button" class="btn btn-secondary btn-outline-light btn-sm">@php
                        $doc = $plan->approvedPonudaDokument();
                        @endphp

                        @if($doc)
                        <a href="{{ asset($doc->path) }}" target="_blank">
                            {{ $doc->filename ?? 'Odobrena ponuda' }}
                        </a>
                        @else
                        <span class="text-muted">—</span>
                        @endif</button>
                    <button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Posalji Upite</button>
                    <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Analiza</button>
                    <small>Verzija dinamike: {{ $item->verzija_dinamike_br ?? 'N/A' }}</small>
                </div>
            </div>
        </div>