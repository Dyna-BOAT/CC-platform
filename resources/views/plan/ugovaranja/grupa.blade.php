<div class="grupaRadovaContainer" data-id="{{ $item->id }}">
    <input type="hidden" name="project_id" value="{{ $project->id }}" />

    <tr
        class="card-row"
        data-grupa="{{ Str::lower($item->grupaRadova->naziv ?? '') }}"
        data-kooperant="{{ Str::lower($item->kooperant ?? '') }}"
        data-status="{{ Str::lower($item->status) }}"
    >
        <input type="hidden" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" />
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
        <td>
            <small>Status</small>
            <select name="items[{{ $index }}][status]" class="form-select">
                <option value="nije_ugovoreno" {{ $item->status == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                <option value="ugovoreno" {{ $item->status == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                <option value="u_toku_ugovaranja" {{ $item->status == 'u_toku_ugovaranja' ? 'selected' : '' }}>U toku ugovaranja</option>
            </select>
        </td>
    </tr>

    <tr class="card-row">
        <td>
            <small>Početak izvođenja</small>
            <input type="date" name="items[{{ $index }}][pocetak_ir]" value="{{ $item->pocetak_ir }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Kraj izvođenja</small>
            <input type="date" name="items[{{ $index }}][kraj_ir]" value="{{ $item->kraj_ir }}" class="form-control form-control-sm">
        </td>
        <td colspan="2">
            <small>Vrednost radova</small>
            <input type="number" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Ugovor</small>
            @if($item->poslednjiUgovorPodizvodjac)
                <a href="https://drive.google.com/file/d/{{ $item->poslednjiUgovorPodizvodjac->google_file_id }}/view" target="_blank">{{ $item->poslednjiUgovorPodizvodjac->google_file_id }}</a>
            @else
                Nema ugovora
            @endif
        </td>
    </tr>

    <tr class="card-row">
        <td>
            <small>Opis angažovanja</small>
            <input type="text" name="items[{{ $index }}][vrsta_angazovanja]" value="{{ $item->vrsta_angazovanja }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Dinamika plaćanja</small>
            <textarea name="items[{{ $index }}][dinamika_placanja]" class="form-control form-control-sm">{{ $item->dinamika_placanja ?? '' }}</textarea>
        </td>
        <td colspan="2">
            <small>Kooperanti</small>
            <textarea name="items[{{ $index }}][nominovani_kooperanti]" class="form-control form-control-sm nominovani">{{ $item->nominovani_kooperanti }}</textarea>
        </td>
        <td>
            <input type="text" class="form-control nominovaniKooperantSearch" placeholder="Unesi ime kooperanta" value="{{ $item->kooperant ?? '' }}" data-plan-id="{{ $item->id }}">
        </td>
    </tr>

    <tr class="card-row">
        <td colspan="6" class="text-center">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Odobrena Ponuda</button>
            <small>Verzija dinamike: {{ $item->verzija_dinamike_br ?? 'N/A' }}</small>
        </td>
    </tr>
</div>
