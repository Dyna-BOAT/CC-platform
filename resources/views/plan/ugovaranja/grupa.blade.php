<tbody class="grupaRadovaContainer" 
       data-grupa="{{ $item->grupaRadova->naziv }}" 
       data-kooperant="{{ $item->kooperant ?? '' }}" 
       data-status="{{ $item->status }}">
    <input type="hidden" name="project_id" value="{{ $project->id }}" />

    <tr class="card-row">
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
        <td>
            <small>Predlog ugovaranja</small>
            @if($item->predlog_ugovaranja)
                <a href="#" class="google-file-link" data-bs-toggle="tooltip" title="{{ $item->predlog_ugovaranja }}">
                    Pogledaj fajl
                </a>
            @endif
            <input type="file" name="items[{{ $index }}][predlog_ugovaranja]" class="form-control form-control-sm mt-2">
        </td>
    </tr>

    <!-- Drugi, treći i četvrti red ostaju isti kao pre, samo unutar istog tbody -->

</tbody>
