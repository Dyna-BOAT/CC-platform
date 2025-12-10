<template id="rowTemplate">
    <tr class="card-row">
        <td rowspan="3" class="text-center align-middle">1</td>
        <td>
            <small>Grupa radova</small>
            <input type="text" name="items[{{ $index }}[grupa_radova]" class="form-control form-control-sm" value="{{ $item->grupa_radova ?? '' }}">
        </td>
        <td>
            <small>Vrsta obračuna</small>
            <input type="text" name="vrsta_obracuna[]" class="form-control form-control-sm" value="{{ $item->vrsta_obracuna ?? '' }}">
        </td>
        <td>
            <small>Kooperanti</small>
            <input type="text" name="kooperanti[]" class="form-control form-control-sm" value="{{ $item->kooperanti ?? '' }}">
        </td>
        <td>
            <small>Status</small>
            <select name="items[{{ $index }}][status]" class="form-select">
                <option value="nije_ugovoreno" {{ optional($item)->status == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                <option value="ugovoreno" {{ optional($item)->status == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                <option value="u_toku" {{ optional($item)->status == 'u_toku' ? 'selected' : '' }}>U toku ugovaranja</option>
            </select>

        </td>
        <td>
            <small>Predlog ugovaranja</small>
            <input type="file" name="predlog_ugovaranja[]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Vrsta angažovanja</small>
            <input type="text" name="vrsta_angazovanja[]" class="form-control form-control-sm">
        </td>
    </tr>

    <tr class="card-row">
        <td>
            <small>Krajnji datum odobrenja</small>
            <input type="date" name="krajnji_datum[]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Početak izvođenja</small>
            <input type="date" name="pocetak_radova[]" class="form-control form-control-sm">
        </td>
        <td>
            <small>Potpisivanje ugovora</small>
            <input type="date" name="potpisivanje_ugovora[]" class="form-control form-control-sm">
        </td>
        <td colspan="2">
            <small>Dinamika plaćanja</small>
            <textarea name="dinamika_placanja[]" class="form-control form-control-sm"></textarea>
        </td>
        <td>
            <small>Vrednost radova</small>
            <input type="number" name="vrednost_radova[]" class="form-control form-control-sm">
        </td>
    </tr>

    <tr class="card-row">
        <td colspan="2">
            <small>Napomene</small>
            <textarea name="napomene[]" class="form-control form-control-sm"></textarea>
        </td>
        <td colspan="5" class="text-center">
            <button type="button" class="btn btn-primary btn-sm">Lista Ponuda</button>
            <button type="button" class="btn btn-info btn-sm">Upiti</button>
            <button type="button" class="btn btn-warning btn-sm">Analiza</button>
            <button type="button" class="btn btn-success btn-sm">Odobrene Ponude</button>
            <button type="button" class="btn btn-danger btn-sm removeRow">Ukloni</button>
        </td>
    </tr>
</template>