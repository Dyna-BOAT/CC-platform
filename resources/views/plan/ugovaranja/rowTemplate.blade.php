    @php
        $today = \Carbon\Carbon::today();
        $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca)
            ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca)
            : null;
        $isDirector = auth()->user()->hasRole('direktor');
    @endphp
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
            <input type="text" name="items[][kooperanti]" class="form-control form-control-sm">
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
                <td colspan="2">
            <small>Odobreni kooperanti:</small>
            <textarea name="items[][nominovani_kooperanti]" class="form-control form-control-sm nominovani"
                @if($isDirector || ($krajnjiDatum && $krajnjiDatum->gte($today))) disabled @endif
            ></textarea>
        </td>
        <td colspan="2">
            <div class="mb-3">
                <label class="form-label">Dodaj odobrene kooperante:</label>
                <input type="text" class="form-control userSearch komitentSearch" placeholder="Unesi ime ili email." autocomplete="off"
                    @if($isDirector || ($krajnjiDatum && $krajnjiDatum->gte($today))) disabled @endif
                />
            </div>
        </td>
    </tr>
    <tr>
        <td colspan="5" class="text-center">
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openListModal">Lista Ponuda i Upita</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openInquiryModal" data-index="__INDEX__">Pošalji Upite</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openAnalysisModal">Analiza</button>

            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openApprovedModal" data-index="__INDEX__">Odobrena Ponuda</button>

        </td>
    </tr>
    <tr class="brake"></tr>
</template>