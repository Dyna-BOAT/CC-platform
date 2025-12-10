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
    </tr>
    <tr class="card-row" data-grupa="{{ $item->grupa_radova }} {{ $item->kooperant }}" data-status="{{ $item->status }}">
        <td colspan="6" class="text-center">
            <button type="button" class="btn btn-light btn-outline-secondary btn-sm">Lista Ponuda i Upita</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Odobrena Ponuda</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Posalji Upite</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm">Analiza</button>
        </td>
    </tr>
</div>
 <form action="{{ route('ponude.setFinal') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="finalna_ponuda_id" id="finalnaPonudaId">
            <div class="modal-header">
                <h5 class="modal-title" id="finalnaPonudaModalLabel">Izaberi finalnu ponudu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body" id="finalnaPonudaBody">
                <p class="text-muted">Učitavanje dokumenata...</p>
            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj finalnu ponudu</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </form>