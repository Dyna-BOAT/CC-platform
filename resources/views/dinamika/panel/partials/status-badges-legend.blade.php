<details class="mb-3 small dinamika-badges-legend">
    <summary class="text-primary user-select-none" style="cursor: pointer;">
        <i class="bi bi-info-circle"></i> Šta znače bedževi u tabeli?
    </summary>
    <div class="border rounded p-3 mt-2 bg-light">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="fw-semibold mb-2">Kolona „Status”</div>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2">
                        <span class="badge bg-secondary me-1">planirano</span>
                        <span class="badge bg-warning text-dark me-1">u_toku</span>
                        <span class="badge bg-success me-1">zavrseno</span>
                        — status aktivnosti radova na stavci.
                    </li>
                    <li class="mb-2">
                        <span class="badge bg-danger me-1">Kasni start +Nd</span>
                        <span class="badge bg-danger me-1">Kasni kraj +Nd</span>
                        — realni datum je kasniji od planiranog (N = broj dana kašnjenja).
                        Pri čuvanju, ako ova stavka ima naslednike, pojavi se upozorenje koje pozicije će zbog toga kasniti.
                    </li>
                    <li class="mb-2">
                        <span class="badge bg-danger me-1">Kritična</span>
                        <span class="badge bg-dark me-1">STOP</span>
                        — posebna oznaka prioriteta / blokade na stavci.
                    </li>
                    <li>
                        <span class="badge bg-info text-dark me-1">Novo</span>
                        stavka je dodata u ovoj verziji dinamike (nije kopirana iz prethodne).<br>
                        <span class="badge bg-warning text-dark me-1 mt-1">Izmenjeno</span>
                        kopirana iz prethodne verzije i menjana u ovoj (klik → poređenje).<br>
                        <span class="badge bg-light text-dark border me-1 mt-1">Kopirano</span>
                        preuzeta iz prethodne verzije bez izmena.
                    </li>
                </ul>
            </div>
            <div class="col-md-6">
                <div class="fw-semibold mb-2">Ostale oznake</div>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2">
                        <span class="badge bg-warning text-dark"><i class="bi bi-stars"></i> Dopunska ponuda</span>
                        — stavka je označena kao dopunska ponuda.
                    </li>
                    <li class="mb-2">
                        <span class="badge bg-success me-1">Ugovoreno</span>
                        <span class="badge bg-secondary me-1">Nije ugovoreno</span>
                        — veza sa planom podugovaranja (status ugovora).
                    </li>
                    <li class="mb-2">
                        <span class="text-muted">Bez veze sa planom</span>
                        — stavka nije povezana sa stavkom plana ugovaranja.
                    </li>
                    <li>
                        <span class="badge bg-success me-1">Potvrđeno</span>
                        — u potvrđenoj verziji dinamike; izmene nisu dozvoljene.
                    </li>
                </ul>
            </div>
        </div>
    </div>
</details>
