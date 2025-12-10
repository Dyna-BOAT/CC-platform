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
                title="Zamenite postojeći ugovor"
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
    </tr>

    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td colspan="6" class="text-center">
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Odobrena Ponuda</button>
        </td>
    </tr>
</div>
