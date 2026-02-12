<tr class="card-row grupaRadovaContainer" data-grupa="{{ strtolower($item->grupaRadova->naziv ?? '') }}" data-kooperant="{{ strtolower($item->kooperant ?? '') }}" data-status="{{ strtolower($item->status ?? 'nije_ugovoreno') }}">
    <input type="text" name="project_id" value="{{ $project->id }}" hidden />
    <input type="text" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" hidden />
    <td rowspan="4" class="text-center align-middle">{{ $item->sifra }}</td>
    <td>
        <small>Grupa radova</small>
        <input type="text" name="items[{{ $index }}][grupa_radova]" class="form-control form-control-sm" 
        value="{{ $item->grupaRadova->naziv ?? '' }}" disabled>
    </td>
        <td>
            <small>Vrsta radova</small>
            <input type="text" name="items[{{ $index }}][vrsta_radova]" class="form-control form-control-sm" 
            value="{{ $item->vrstaRadova->naziv ?? '' }}" disabled>
        </td>
        <td>
            <small>Pozicija radova</small>
            <input type="text" name="items[{{ $index }}][pozicija_radova]" class="form-control form-control-sm" 
            value="{{ $item->pozicijaRadova->naziv ?? '' }}" disabled>
        </td>
        <td>
            <small>Opis radova</small>
            <input type="text" name="items[{{ $index }}][opis_radova]" class="form-control form-control-sm" 
            value="{{ $item->opis_radova ?? '' }}" disabled>
        </td>
        <!-- <td>
            <small>Šifra</small>
            <input type="text" name="items[{{ $index }}][sifra]" class="form-control form-control-sm" value="{{ $item->sifra ?? '' }}">
        </td> -->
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
            <a href="https://drive.google.com/file/d/{{ $item->predlog_ugovaranja }}/view" 
                target="_blank"
                class="text-decoration-none fw-semibold">
                <i class="bi bi-file-earmark-text"></i> Pogledaj predlog
            </a>
            @else
            <span class="text-muted">Nema predloga</span>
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

    <tr class="card-row" data-grupa="{{ strtolower($item->grupaRadova->naziv ?? '') }}" data-kooperant="{{ strtolower($item->kooperant ?? '') }}" data-status="{{ strtolower($item->status ?? 'nije_ugovoreno') }}">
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
        <!-- <td>
            <small>Šifra ugovaranja</small>
            <input type="text" name="items[{{ $index }}][sifra_ugovaranja]" class="form-control form-control-sm" value="{{ $item->sifra_ugovaranja ?? '' }}">
        </td> -->
        <td>
            <small>Vrednost radova</small>
            <input type="text" inputmode="decimal" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova ? number_format($item->vrednost_radova, 2, ',', '.') : '' }}" placeholder="npr. 5.594.022,00" class="form-control form-control-sm localized-number">
        </td>
        <td>
            <small>Ugovor</small><br />
            @if($item->poslednjiUgovorPodizvodjac)
            <a href="https://drive.google.com/file/d/{{ $item->poslednjiUgovorPodizvodjac->google_file_id }}/view" target="_blank" class="text-decoration-none fw-semibold">
                <i class="bi bi-file-earmark-pdf"></i> Pogledaj ugovor
            </a>
            <br><small class="text-muted">Uploadovan: {{ $item->poslednjiUgovorPodizvodjac->created_at->format('d.m.Y') }}</small>
            @else
            <span class="text-muted">Nema ugovora</span>
            @endif
            <!-- ako je Pravna sluzba -->
            @if(auth()->user()->hasAnyRole(['Pravnik', 'admin']))
            <input type="file" name="items[{{ $index }}][ugovor]"
                data-bs-toggle="tooltip"
                title="Zamenite postojeći"
                class="form-control form-control-sm mt-2">
            @endif
        </td>
    </tr>

    <tr class="card-row" data-grupa="{{ strtolower($item->grupaRadova->naziv ?? '') }}" data-kooperant="{{ strtolower($item->kooperant ?? '') }}" data-status="{{ strtolower($item->status ?? 'nije_ugovoreno') }}">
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
                    data-index="{{ $index }}"
                    @if($isDirector || ($krajnjiDatum && $krajnjiDatum->gte($today))) disabled @endif
                />
            </div>
            <!-- <input type="text" name="items[{{ $index }}][kooperant]" class="form-control form-control-sm" value="{{ $item->kooperant ?? '' }}"> -->
        </td>
    </tr>

    <tr class="card-row" data-grupa="{{ strtolower($item->grupaRadova->naziv ?? '') }}" data-kooperant="{{ strtolower($item->kooperant ?? '') }}" data-status="{{ strtolower($item->status ?? 'nije_ugovoreno') }}">
        <td colspan="6" class="text-center">
            <!-- <button type="button" class="btn btn-secondary btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#offerModal{{ $index }}">Odobrena Ponuda</button> -->
            @php $hasFiles = isset($item->files) && $item->files->isNotEmpty(); @endphp
            <button type="button" class="btn {{ $hasFiles ? 'btn-primary' : 'btn-warning' }} btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#documentsModal{{ $item->id }}">
                Dokumenta
            </button>
            <!-- @if(auth()->user()->hasAnyRole([ -->
                <!-- 'admin','Koordinator projekta','Rukovodilac radova na gradilištu AG']))
                <form method="POST" action="{{ route('plan-ugovaranja.deleteStavka', $item->id) }}" 
                style="display:inline; margin-left:6px;" 
                onsubmit="return confirm('Obrisati stavku plana? Ova akcija je nepovratna.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-danger">Obriši</button>
                </form> -->
            @endif
            <!-- <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#uploadModal{{ $index }}">
                Upload fajlova
            </button> -->
            <a href="{{ route('plan-ugovaranja.timeline-history', $item->id) }}" class="btn btn-secondery btn-sm btn-outline-dark">
                📜 Istorija izmena
            </a>
            <small>Verzija dinamike: {{ $item->verzija_dinamike_br ?? 'N/A' }}
                @php
                    $status = $planStatuses[$item->id] ?? 'bez_promene';
                    $isOtpis = collect($missingItems ?? [])->pluck('plan_id')->contains($item->id);
                @endphp
                @if($isOtpis)
                    <span class="badge bg-danger ms-2">Otpisana u poslednjem importu</span>
                @else
                    @if($status == 'nova')
                        <span class="badge bg-success ms-2">Nova stavka</span>
                    @elseif($status == 'izmenjeno')
                        <span class="badge bg-warning text-dark ms-2">Izmenjeno (u odnosu na prethodnu verziju)</span>
                    @endif
                    @if(isset($selectedVerzija) && $selectedVerzija && $item->verzija_dinamike_br == $selectedVerzija)
                        <span class="badge bg-info text-dark ms-2">Odabrana verzija</span>
                    @endif
                @endif
            </small>
        </td>
    </tr>
