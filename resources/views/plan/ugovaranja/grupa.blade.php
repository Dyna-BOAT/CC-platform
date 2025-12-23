<div class="grupaRadovaContainer">

    <!-- Hidden row for search/filter -->
    <tr class="card-row d-none"
        data-grupa="{{ Str::lower($item->grupaRadova->naziv ?? '') }}"
        data-status="{{ Str::lower($item->status) }}"
        data-kooperant="{{ Str::lower($item->kooperant ?? '') }}">
        <input type="text" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" hidden />
        <input type="text" name="items[{{ $index }}][grupa_radova]" value="{{ $item->grupaRadova->naziv ?? '' }}" hidden />
        <input type="text" name="items[{{ $index }}][vrsta_radova]" value="{{ $item->vrstaRadova->naziv ?? '' }}" hidden />
        <input type="text" name="items[{{ $index }}][pozicija_radova]" value="{{ $item->pozicijaRadova->naziv ?? '' }}" hidden />
        <input type="text" name="items[{{ $index }}][opis_radova]" value="{{ $item->opis_radova ?? '' }}" hidden />
    </tr>

    @php
        $today = \Carbon\Carbon::today();
        $krajnjiDatum = isset($item->krajnji_datum_odobrenje_podizvodjaca) 
                        ? \Carbon\Carbon::parse($item->krajnji_datum_odobrenje_podizvodjaca) 
                        : null;
        $isDirector = auth()->user()->hasAnyRole(['direktor', 'izvrsni_direktor']);
    @endphp

    <!-- Visible interactive rows -->
    <tr class="card-row">
        <td rowspan="4" class="text-center align-middle">{{ $item->id }}</td>
        <td>
            <small>Nominovani Kooperant</small>
            <input type="text" name="items[{{ $index }}][kooperant]" class="form-control nominovaniKooperantSearch" value="{{ $item->kooperant ?? '' }}" data-plan-id="{{ $item->id }}" @if($isDirector || ($krajnjiDatum && $krajnjiDatum->gte($today))) disabled @endif>
            <input type="hidden" name="items[{{ $index }}][kooperant_id]" class="kooperantId" value="{{ $item->kooperant_id ?? '' }}">
        </td>
        <td colspan="5">
            <label class="form-label">Predlog podizvođača:</label>
            <input type="text" class="form-control userSearch komitentSearch" placeholder="Unesi ime ili email." autocomplete="off">
        </td>
    </tr>

    <tr class="card-row">
        <td><small>Krajnji datum odobrenja</small>
            <input type="date" name="items[{{ $index }}][krajnji_datum_odobrenje_podizvodjaca]" value="{{ $item->krajnji_datum_odobrenje_podizvodjaca }}" class="form-control form-control-sm">
        </td>
        <td><small>Početak izvođenja</small>
            <input type="date" name="items[{{ $index }}][pocetak_ir]" value="{{ $item->pocetak_ir }}" class="form-control form-control-sm">
        </td>
        <td><small>Kraj izvođenja</small>
            <input type="date" name="items[{{ $index }}][kraj_ir]" value="{{ $item->kraj_ir }}" class="form-control form-control-sm">
        </td>
        <td><small>Potpisivanje ugovora</small>
            <input type="date" name="items[{{ $index }}][potpisivanje_ugovora]" value="{{ $item->potpisivanje_ugovora }}" class="form-control form-control-sm">
        </td>
        <td><small>Vrednost radova</small>
            <input type="number" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova }}" class="form-control form-control-sm">
        </td>
        <td>
            <small>Ugovor</small>
            @if($item->ugovor)
                <a href="#" class="google-file-link text-decoration-none fw-semibold mt-2" data-file-name="{{ $item->ugovor }}" data-bs-toggle="tooltip" title="{{ $item->ugovor }}">Pogledaj fajl</a><br />
            @endif
            @if(auth()->user()->hasAnyRole(['Rukovodilac pravne službe', 'admin']))
                <input type="file" name="items[{{ $index }}][ugovor]" class="form-control form-control-sm mt-2" data-bs-toggle="tooltip" title="Zamenite postojeći">
            @endif
        </td>
    </tr>

    <tr class="card-row">
        <td><small>Opis angažovanja</small>
            <input type="text" name="items[{{ $index }}][vrsta_angazovanja]" value="{{ $item->vrsta_angazovanja }}" class="form-control form-control-sm">
        </td>
        <td><small>Dinamika plaćanja</small>
            <textarea name="items[{{ $index }}][dinamika_placanja]" class="form-control form-control-sm">{{ $item->dinamika_placanja ?? '' }}</textarea>
        </td>
        <td colspan="1"><small>Napomene</small>
            <textarea name="items[{{ $index }}][napomene]" class="form-control form-control-sm">{{ $item->napomene }}</textarea>
        </td>
        <td colspan="2"><small>Kooperanti za slanje upita</small>
            <textarea name="items[{{ $index }}][nominovani_kooperanti]" class="form-control form-control-sm nominovani" @if($isDirector || ($krajnjiDatum && $krajnjiDatum->gte($today))) disabled @endif>{{ $item->nominovani_kooperanti }}</textarea>
        </td>
        <td colspan="1">
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Odobrena Ponuda</button>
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

<!-- INCLUDE JS SCRIPTS -->

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tableBody = document.getElementById('tableBody');
    const searchGrupa = document.getElementById('searchGrupaRadova');
    const searchStatus = document.getElementById('searchStatus');

    if(searchGrupa) {
        searchGrupa.addEventListener('input', function() {
            const searchText = this.value.toLowerCase();
            tableBody.querySelectorAll('.card-row').forEach(row => {
                const grupa = row.dataset.grupa?.toLowerCase() || '';
                const kooperant = row.dataset.kooperant?.toLowerCase() || '';
                row.style.display = (grupa.includes(searchText) || kooperant.includes(searchText)) ? '' : 'none';
            });
        });
    }

    if(searchStatus) {
        searchStatus.addEventListener('change', function() {
            const searchText = this.value.toLowerCase();
            tableBody.querySelectorAll('.card-row').forEach(row => {
                const status = row.dataset.status?.toLowerCase() || '';
                row.style.display = status.includes(searchText) ? '' : 'none';
            });
        });
    }
});
</script>

<script>
document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll("input.komitentSearch").forEach(input => {
        const results = document.createElement("ul");
        results.className = "list-group position-absolute mt-1 w-100";
        input.parentNode.style.position = "relative";
        input.parentNode.appendChild(results);

        const textArea = input.closest('td').querySelector("textarea.nominovani") ||
            input.closest('tr').querySelector("textarea.nominovani");

        const selectedUsersContainer = document.createElement("div");
        selectedUsersContainer.className = "mt-2 d-flex flex-wrap gap-2";
        input.parentNode.appendChild(selectedUsersContainer);

        let timeout = null;
        let selectedUsers = [];

        input.addEventListener("input", function() {
            const query = input.value.trim();
            clearTimeout(timeout);
            results.innerHTML = "";
            if(query.length < 2) return;

            timeout = setTimeout(() => {
                fetch(`/partners/search?q=${encodeURIComponent(query)}`)
                .then(res => res.json())
                .then(data => {
                    results.innerHTML = "";
                    if(!data.length) { results.innerHTML = `<li class="list-group-item">Nema rezultata</li>`; return; }

                    data.forEach(user => {
                        const li = document.createElement("li");
                        li.className = "list-group-item list-group-item-action";
                        li.textContent = user.naziv;
                        li.dataset.id = user.id;

                        li.addEventListener("click", () => {
                            if(!selectedUsers.find(u => u.id === user.id)) {
                                selectedUsers.push(user);
                                let current = textArea.value.trim();
                                if(current && !current.endsWith(',')) current += ', ';
                                textArea.value = current + user.naziv;

                                const tag = document.createElement("span");
                                tag.className = "badge bg-primary d-flex align-items-center gap-1";
                                tag.style.padding = "0.5em 0.75em";
                                tag.style.fontSize = "0.9em";

                                const nameSpan = document.createElement("span");
                                nameSpan.textContent = user.naziv;

                                const removeBtn = document.createElement("button");
                                removeBtn.type = "button";
                                removeBtn.className = "btn-close btn-close-white btn-sm ms-1";
                                removeBtn.style.fontSize = "0.6em";

                                removeBtn.addEventListener("click", () => {
                                    selectedUsers = selectedUsers.filter(u => u.id !== user.id);
                                    tag.remove();
                                    textArea.value = selectedUsers.map(u => u.naziv).join(', ');
                                });

                                tag.appendChild(nameSpan);
                                tag.appendChild(removeBtn);
                                selectedUsersContainer.appendChild(tag);
                            }
                            input.value = "";
                            results.innerHTML = "";
                        });
                        results.appendChild(li);
                    });
                })
                .catch(err => console.error("Greška:", err));
            }, 300);
        });
    });
});
</script>
