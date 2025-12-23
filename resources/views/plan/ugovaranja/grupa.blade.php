<div class="grupaRadovaContainer">
    <input type="text" name="project_id" value="{{ $project->id }}" hidden />
    <tr class="card-row" data-grupa="{{ $item->grupaRadova->naziv }}" data-kooperant="{{ $item->kooperant ?? '' }}" data-status="{{ $item->status }}">
        <input type="text" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" hidden />
        <td rowspan="4" class="text-center align-middle">{{ $item->id }}</td>
        <td>
            <small>Grupa radova</small>
            <input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control form-control-sm" value="{{ $item->grupaRadova->naziv ?? '' }}">
        </td>
        <td>
            <small>Vrsta radova</small>
            <input type="text" name="items[{{ $index }}][vrsta_radova]" class="form-control form-control-sm" value="{{ $item->vrstaRadova->naziv ?? '' }}">
        </td>
        <td>
            <small>Pozicija radova</small>
            <input type="text" name="items[{{ $index }}][pozicija_radova]" class="form-control form-control-sm" value="{{ $item->pozicijaRadova->naziv ?? '' }}">
        </td>
        <td>
            <small>Opis radova</small>
            <input type="text" name="items[{{ $index }}][opis_radova]" class="form-control form-control-sm" value="{{ $item->opis_radova ?? '' }}">
        </td>
        <!-- <td>
            <small>Vrsta obračuna</small>
            <input type="text" name="items[{{ $index }}][vrsta_obracuna]" class="form-control form-control-sm" value="{{ $item->vrsta_obracuna ?? '' }}">
        </td> -->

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
    </tr>

    @php
    $today = \Carbon\Carbon::today();
    $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca)
    ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca)
    : null;
    $isDirector = auth()->user()->hasAnyRole(['direktor', 'izvrsni_direktor']);
    @endphp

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
            <small>Kraj izvođenja</small>
            <input type="date" name="items[{{ $index }}][kraj_ir]" value="{{ $item->kraj_ir }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Potpisivanje ugovora</small>
            <input type="date" name="items[{{ $index }}][potpisivanje_ugovora]" value="{{ $item->potpisivanje_ugovora }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Vrednost radova</small>
            <input type="number" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Ugovor</small><br />
            @if($item->poslednjiUgovorPodizvodjac)
            <a href="https://drive.google.com/file/d/{{ $item->poslednjiUgovorPodizvodjac->google_file_id }}/view" target="_blank" class="text-decoration-none fw-semibold">
                {{ $item->poslednjiUgovorPodizvodjac->google_file_id }}
            </a>
            @else
            Nema ugovora
            @endif
            <!-- ako je Pravna sluzba -->
            @if(auth()->user()->hasAnyRole(['Rukovodilac pravne službe', 'admin']))
            <input type="file" name="items[{{ $index }}][ugovor]"
                data-bs-toggle="tooltip"
                title="Zamenite postojeći"
                class="form-control form-control-sm mt-2">
            @endif
        </td>
    </tr>

    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td>
            <small>Opis angažovanja</small>
            <input type="text"
                name="items[{{ $index }}][vrsta_angazovanja]"
                value="{{ $item->vrsta_angazovanja }}"
                class="form-control form-control-sm"
                data-toggle="tooltip" data-placement="top" title="M Materijal, R Rad, MR Materijal i rad">
        </td>
        <td>
            <small>Dinamika plaćanja</small>
            <textarea name="items[{{ $index }}][dinamika_placanja]" class="form-control form-control-sm">{{ $item->dinamika_placanja ?? '' }}</textarea>
        </td>
        <td colspan="1">
            <small>Napomene</small>
            <textarea name="items[{{ $index }}][napomene]" class="form-control form-control-sm">{{ $item->napomene }}</textarea>
        </td>
        <td colspan="1">
            <small>Kooperanti za slanje upita:</small>
            <textarea name="items[{{ $index }}][nominovani_kooperanti]" class="form-control form-control-sm nominovani"
                @if($isDirector || ($krajnjiDatum !=null && $krajnjiDatum->gte($today))) disabled @endif
            >{{ $item->nominovani_kooperanti }}</textarea>
        </td>
        <td colspan="1">
            <div>
                <label class="form-label">Predlog podizvođača:</label>
                <input type="text" class="form-control userSearch komitentSearch" placeholder="Unesi ime ili email." autocomplete="off" />
            </div>
        </td>
        <td>
            <small>Nominovani Kooperant</small>
            <div>
                <input type="text"
                    name="items[{{ $index }}][kooperant]"
                    class="form-control nominovaniKooperantSearch"
                    placeholder="Unesi ime kooperanta"
                    autocomplete="off"
                    value="{{ $item->kooperant ?? '' }}"
                    data-plan-id="{{ $item->id }}"
                    @if($isDirector || ($krajnjiDatum && $krajnjiDatum->gte($today))) disabled @endif
                />
            </div>
            <!-- <input type="text" name="items[{{ $index }}][kooperant]" class="form-control form-control-sm" value="{{ $item->kooperant ?? '' }}"> -->
        </td>
    </tr>

    <tr class="card-row" data-grupa="{{ $item->grupaRadova->naziv }}" data-kooperant="{{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td colspan="6" class="text-center">
            <!-- <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Posalji upite</button> -->
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Odobrena Ponuda</button>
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
                @php
                $matchingPonude = $planPonudeMap[$item->id] ?? collect();
                @endphp

                @if($matchingPonude->isEmpty())
                <p>Nema odobrenih ponuda za ovaj plan.</p>
                @else
                @foreach($matchingPonude as $ponuda)

                <td>{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->naziv_ponudjaca }}</td>
                <td>{{ $ponuda->vrednost_radova }}</td>
                <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                <td>
                    @foreach($ponuda->documents as $doc)
                    <a href="{{ asset($doc->path ?? '#') }}" target="_blank">{{ $doc->filename }}</a><br>
                    @endforeach
                </td>
                </tr>
                @endforeach
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary closeModal" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>
<script>
    $(document).ready(function() {
        $('.nominovaniKooperantSearch').each(function() {
            let $input = $(this);

            $input.on('input', function() {
                let term = $(this).val();
                if (term.length < 1) return;

                let planId = $input.data('plan-id');

                $.get("{{ route('partners.search') }}", {
                    q: term,
                    plan_id: planId,
                    onlyApproved: 1
                }, function(data) {
                    let dropdown = $('<div class="autocomplete-dropdown"></div>').css({
                        position: 'absolute',
                        zIndex: 9999,
                        background: '#fff',
                        border: '1px solid #ccc'
                    });
                    dropdown.empty();
                    data.forEach(item => {
                        let option = $('<div class="autocomplete-item"></div>').text(item.naziv);
                        option.on('click', function() {
                            $input.val(item.naziv);
                            dropdown.remove();
                        });
                        dropdown.append(option);
                    });
                    $('.autocomplete-dropdown').remove();
                    $input.after(dropdown);
                });
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('.nominovaniKooperantSearch').length) {
                    $('.autocomplete-dropdown').remove();
                }
            });
        });
    });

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