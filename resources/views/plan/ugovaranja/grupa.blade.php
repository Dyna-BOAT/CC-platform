<tr class="card-row grupaRadovaContainer" data-grupa="{{ strtolower($item->grupaRadova->naziv ?? '') }}" data-kooperant="{{ strtolower($item->kooperant ?? '') }}" data-status="{{ strtolower($item->status ?? 'nije_ugovoreno') }}">
    @php $canSeeMoney = $canSeeMoney ?? (auth()->user()?->canSeeFinanceSensitiveValues() ?? false); @endphp
    <input type="text" name="project_id" value="{{ $project->id }}" hidden />
    <input type="text" name="items[{{ $index }}][plan_id]" value="{{ $item->id }}" hidden />
    <td rowspan="4" class="text-center align-middle">{{ $item->sifra_ugovaranja }} / {{ $item->id }}</td>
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
            @php
                $statusRaw = (string) ($item->status ?? 'nije_ugovoreno');
                $statusKey = str_replace(' ', '_', $statusRaw);
            @endphp
            <select name="items[{{ $index }}][status]" class="form-select">
                <option value="{{ $statusKey === 'nije_ugovoreno' ? $statusRaw : 'nije_ugovoreno' }}" {{ $statusKey === 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                <option value="ugovoreno" {{ $statusKey === 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                <option value="{{ $statusKey === 'u_toku_ugovaranja' ? $statusRaw : 'u_toku_ugovaranja' }}" {{ $statusKey === 'u_toku_ugovaranja' ? 'selected' : '' }}>U toku ugovaranja</option>
            </select>
        </td>
        <td>
            @php $docCheckOk = ($docCheckPassedByPlan[$item->id] ?? false); @endphp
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
            <div class="mt-1">
                <button type="button"
                    class="btn btn-sm {{ $docCheckOk ? 'btn-outline-success' : 'btn-outline-warning' }} js-doc-check-open"
                    data-plan-id="{{ $item->id }}"
                    data-project-id="{{ $project->id }}"
                    data-bs-toggle="modal"
                    data-bs-target="#docCheckModal">
                    {{ $docCheckOk ? 'Parametri OK' : 'Čekiranje parametara' }}
                </button>
            </div>
            <input type="file" name="items[{{ $index }}][predlog_ugovaranja]"
                data-bs-toggle="tooltip"
                title="{{ $docCheckOk ? 'Zamenite postojeći' : 'Prvo potvrdite čekiranje parametara' }}"
                class="form-control form-control-sm mt-2 js-predlog-upload"
                data-plan-id="{{ $item->id }}"
                @disabled(! $docCheckOk)>
            @unless($docCheckOk)
                <div class="small text-warning mt-1">Upload otključan posle potvrde čekiranja parametara.</div>
            @endunless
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
            @if($canSeeMoney)
                <input type="text" inputmode="decimal" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova ? number_format($item->vrednost_radova, 2, ',', '.') : '' }}" placeholder="npr. 5.594.022,00" class="form-control form-control-sm localized-number">
            @else
                <input type="hidden" name="items[{{ $index }}][vrednost_radova]" value="{{ $item->vrednost_radova !== null ? number_format((float) $item->vrednost_radova, 2, '.', '') : '' }}">
                <div class="form-control form-control-sm bg-light text-muted">—</div>
            @endif
        </td>
        <td>
            <small>Ugovor</small><br />
            @php
                $ugovori = $item->ugovoriPodizvodjaca ?? collect();
                $lastUgov = $item->poslednjiUgovorPodizvodjac;
            @endphp

            @if(($ugovori?->count() ?? 0) > 0)
                <div class="small text-muted mb-1">Ugovori: {{ $ugovori->count() }}</div>
                <ul class="mb-1 ps-3">
                    @foreach($ugovori as $u)
                        <li class="mb-1">
                            @if(!empty($u->google_file_id))
                                <a href="https://drive.google.com/file/d/{{ $u->google_file_id }}/view"
                                   target="_blank"
                                   class="text-decoration-none fw-semibold">
                                    <i class="bi bi-file-earmark-pdf"></i>
                                    {{ optional($u->partner)->naziv ?? ('Ugovor #' . $u->id) }}
                                </a>
                            @else
                                <span class="fw-semibold">{{ optional($u->partner)->naziv ?? ('Ugovor #' . $u->id) }}</span>
                                <span class="text-muted">(nema fajla)</span>
                            @endif

                            @if(($u->aneksi?->count() ?? 0) > 0)
                                <div class="mt-1">
                                    <span class="text-muted" style="font-size: 12px;">Aneksi:</span>
                                    @foreach($u->aneksi as $ax)
                                        @if(!empty($ax->path))
                                            <a href="{{ Storage::disk($ax->storage_disk)->url($ax->path) }}"
                                               target="_blank"
                                               class="btn btn-xs btn-outline-info ms-1">
                                                {{ $ax->original_name ? 'Aneks' : 'Aneks' }}
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if($lastUgov)
            <a href="https://drive.google.com/file/d/{{ $lastUgov->google_file_id }}/view" target="_blank" class="text-decoration-none fw-semibold">
                <i class="bi bi-file-earmark-pdf"></i> Pogledaj ugovor (poslednji)
            </a>
            <!-- <br><small class="text-muted">Uploadovan: {{ $lastUgov->created_at->format('d.m.Y') }}</small> -->

            {{-- Sažetak BZnR / otpad / garancije ako postoje podaci --}}
            @php
                $hasBznr = !is_null($lastUgov->bznr);
                $hasOtpad = !is_null($lastUgov->otpad);
                $hasAnyGuarantee =
                    $lastUgov->bankarska_garancija ||
                    $lastUgov->menica ||
                    $lastUgov->avans ||
                    $lastUgov->dobro_izvrsenje_posla ||
                    $lastUgov->garancija_garantni_rok ||
                    $lastUgov->depozit;
            @endphp
            @if($hasBznr || $hasOtpad || $hasAnyGuarantee)
                <div class="mt-1 small text-muted">
                    @if($hasBznr)
                        <div>Sporazum o BZnR: {{ $lastUgov->bznr ? 'Da' : 'Ne' }}</div>
                    @endif
                    @if($hasOtpad)
                        <div>Uputstvo (otpad): {{ $lastUgov->otpad ? 'Da' : 'Ne' }}</div>
                    @endif
                    @if($hasAnyGuarantee)
                        <div>
                            Garancija / instrument:
                            @if($lastUgov->bankarska_garancija)
                                <span>Bankarska garancija</span>
                            @elseif($lastUgov->menica)
                                <span>Menična</span>
                            @else
                                <span>-</span>
                            @endif
                        </div>
                        @php
                            $sub = [];
                            if ($lastUgov->avans) $sub[] = 'Avans';
                            if ($lastUgov->dobro_izvrsenje_posla) $sub[] = 'Dobro izvršenje posla';
                            if ($lastUgov->garancija_garantni_rok) $sub[] = 'Garancija';
                            if ($lastUgov->depozit) $sub[] = 'Depozit';
                        @endphp
                        @if(!empty($sub))
                            <div>Podpolja: {{ implode(', ', $sub) }}<br /></div>
                        @endif
                    @endif
                </div>
            @endif
            @else
            <span class="text-muted">Nema ugovora</span>
            @endif
            <!-- ako je Pravna sluzba -->
            @if(auth()->user()->hasAnyRole(['Pravnik', 'admin']))
            <input type="file" name="items[{{ $index }}][ugovor]"
                data-bs-toggle="tooltip"
                title="Zamenite postojeći"
                class="form-control form-control-sm mt-2">
                <div class="mt-2 d-flex gap-2">
                    <!-- <button type="button" class="btn btn-success btn-sm btn-upload-ugovor">Potvrdi</button> -->
                    <span class="upload-status text-muted small" style="align-self:center;">&nbsp;</span>
                </div>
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
            <small>Odobren Kooperant</small>
            <div>
                @if($item->poslovni_partner_id)
                <input type="hidden" name="items[{{ $index }}][kooperant_id]" value="{{ $item->poslovni_partner_id }}">
                @endif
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
            <!-- <button type="button" class="btn {{ $hasFiles ? 'btn-primary' : 'btn-warning' }} btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#documentsModal{{ $item->id }}">
                Dokumenta
            </button> -->
            <button type="button" class="btn btn-secondary btn-sm btn-outline-dark ms-2" data-bs-toggle="modal" data-bs-target="#uploadContractModal{{ $item->id }}">
                Ugovor & Sporazumi
            </button>
            <!-- <button type="button" class="btn btn-info btn-sm btn-outline-dark ms-2" data-bs-toggle="modal" data-bs-target="#tagDinamikaModal{{ $item->id }}">
                Taguj Dinamika
            </button> -->
          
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
            <div class="badge bg-danger ms-2">
                 {{ $item->id }}
            </div>

            @php
                $odobrenaPonuda = $item->relationLoaded('odobrenaListaPonuda')
                    ? $item->odobrenaListaPonuda
                    : ($item->odobrena_lista_ponuda_id ? \App\Models\ListaPonuda::with('poslovniPartner')->find($item->odobrena_lista_ponuda_id) : null);
                $odobrenaDoc = $item->relationLoaded('odobrenaPonuda') ? $item->odobrenaPonuda : null;
                $odobrenaPlanFile = $item->relationLoaded('files')
                    ? $item->files->where('type', 'odobrena_ponuda')->whereNotNull('google_file_id')->sortByDesc('id')->first()
                    : null;
            @endphp
            @if($odobrenaPonuda || $odobrenaDoc || $odobrenaPlanFile)
                <div class="mt-2 small">
                    <span class="badge bg-darkblue">Odobrena ponuda</span>
                    @php
                        $kooperantNaziv = $item->kooperant
                            ?? $odobrenaPonuda->poslovniPartner?->naziv
                            ?? $odobrenaDoc?->ponuda?->poslovniPartner?->naziv
                            ?? $odobrenaDoc?->ponuda?->naziv_ponudjaca
                            ?? $odobrenaPonuda->naziv_ponudjaca
                            ?? 'N/A';
                        $kooperantId = $item->poslovni_partner_id ?? $odobrenaPonuda->poslovni_partner_id ?? $odobrenaDoc?->ponuda?->poslovni_partner_id ?? null;
                        $vred = $item->vrednost_radova ?? $odobrenaPonuda->vrednost_radova ?? $odobrenaDoc?->ponuda?->vrednost_radova ?? null;
                        $valuta = $item->valuta ?? null;
                    @endphp
                    {{ $kooperantNaziv }}
                    @if($kooperantId)
                        <span class="text-muted">(#{{ $kooperantId }})</span>
                    @endif
                    @if($vred && $canSeeMoney)
                        — {{ number_format($vred, 2, ',', '.') }}{{ $valuta ? (' ' . $valuta) : '' }}
                    @endif
                    @if($odobrenaDoc?->google_file_id)
                        <a href="https://drive.google.com/file/d/{{ $odobrenaDoc->google_file_id }}/view" target="_blank" class="btn btn-sm btn-link p-0 ms-2">Odobrena ponuda</a>
                    @endif
                    @if($odobrenaDoc?->saglasnost_google_file_id)
                        <a href="https://drive.google.com/file/d/{{ $odobrenaDoc->saglasnost_google_file_id }}/view" target="_blank" class="btn btn-sm btn-link p-0 ms-2">Saglasnost</a>
                    @endif
                    @if($odobrenaPlanFile?->google_file_id)
                        <a href="https://drive.google.com/file/d/{{ $odobrenaPlanFile->google_file_id }}/view" target="_blank" class="btn btn-sm btn-link p-0 ms-2">Odobrena (upload na plan)</a>
                    @endif
                </div>
            @endif

            @php
                $ugovori = $item->relationLoaded('ugovoriPodizvodjaca') ? ($item->ugovoriPodizvodjaca ?? collect()) : collect();
                $ugovorFile = $item->relationLoaded('files')
                    ? $item->files->where('type', 'ugovor')->sortByDesc('id')->first()
                    : null;
                $aneksi = $ugovori->flatMap(fn($u) => $u->aneksi ?? collect())->values();
            @endphp
            @if(($ugovorFile && $ugovorFile->filename) || $ugovori->isNotEmpty() || $aneksi->isNotEmpty())
                <div class="mt-1 small">
                    <span class="badge bg-primary">Ugovori</span>
                    @if($ugovorFile && $ugovorFile->filename)
                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($ugovorFile->filename) }}" target="_blank" class="btn btn-sm btn-link p-0 ms-2">Ugovor (fajl)</a>
                    @endif
                    @if($ugovori->isNotEmpty())
                        <span class="text-muted ms-1">({{ $ugovori->count() }})</span>
                    @endif

                    @if($aneksi->isNotEmpty())
                        <span class="badge bg-info text-dark ms-2">Aneksi</span>
                        <span class="text-muted ms-1">({{ $aneksi->count() }})</span>
                        @foreach($aneksi as $ax)
                            @if(!empty($ax->path) && !empty($ax->storage_disk))
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk($ax->storage_disk)->url($ax->path) }}" target="_blank" class="btn btn-sm btn-link p-0 ms-2">
                                    Aneks
                                </a>
                            @endif
                        @endforeach
                    @endif
                </div>
            @endif
            @php
                $dinamikeCount = $item->dinamike ? $item->dinamike->count() : 0;
                $dinamikeUOdobrenoj = ($item->odobrena_lista_ponuda_id && $dinamikeCount > 0)
                    ? $item->dinamike->where('odobrena_lista_ponuda_id', $item->odobrena_lista_ponuda_id)
                    : collect();
            @endphp
            @if($dinamikeCount > 0)
                <a href="{{ route('plan-ugovaranja.show-dinamika', $item->id) }}" class="btn btn-sm btn-outline-info ms-2">
                    Stavke dinamike ({{ $dinamikeCount }})
                    @if($item->odobrena_lista_ponuda_id)
                        <span class="ms-1">— odobreno: {{ $dinamikeUOdobrenoj->count() }}</span>
                    @endif
                </a>
            @endif
        </td>
    </tr>

    <!-- Upload Contract Modal -->
    <div class="modal fade" id="uploadContractModal{{ $item->id }}" tabindex="-1" aria-labelledby="uploadContractModalLabel{{ $item->id }}" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="uploadContractModalLabel{{ $item->id }}">Upload ugovora i pratećih dokumenata</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            {{-- Note: inputs are named under items[index] so they are included in the outer form submission --}}
                @if($item->poslednjiUgovorPodizvodjac)
                <div class="mb-3">
                    <label class="form-label"><small>Poslednji ugovor podizvođača</small></label><br />
                    <a href="https://drive.google.com/file/d/{{ $item->poslednjiUgovorPodizvodjac->google_file_id }}/view" target="_blank" class="text-decoration-none">
                        <i class="bi bi-file-earmark-pdf"></i> Pogledaj poslednji ugovor
                    </a>
                    <br><small class="text-muted">Uploadovan: {{ $item->poslednjiUgovorPodizvodjac->created_at->format('d.m.Y') }}</small>
                </div>
                @endif
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label"><small>Sporazum o BZnR</small></label>
                    @php $hasSporazum = (bool) optional($item->poslednjiUgovorPodizvodjac)->bznr; @endphp
                    <div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="items[{{ $index }}][sporazum_bznr_present]" id="sporazum_yes{{ $item->id }}" value="1" {{ $hasSporazum ? 'checked' : '' }}>
                            <label class="form-check-label" for="sporazum_yes{{ $item->id }}">Da</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="items[{{ $index }}][sporazum_bznr_present]" id="sporazum_no{{ $item->id }}" value="0" {{ !$hasSporazum ? 'checked' : '' }}>
                            <label class="form-check-label" for="sporazum_no{{ $item->id }}">Ne</label>
                        </div>
                    </div>
                </div>
                        <!-- Tag Dinamika Modal -->
                        <!-- <div class="modal fade" id="tagDinamikaModal{{ $item->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-lg modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Taguj Dinamika pozicije za stavku {{ $item->id }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        @if(isset($item->files) && $item->files->isNotEmpty())
                                        <div class="mb-3">
                                                <label class="form-label">Izaberi dokument</label>
                                                <select id="tag_doc_select_{{ $item->id }}" class="form-select">
                                                        <option value="">-- Izaberi dokument --</option>
                                                        @foreach($item->ugovoriPodizvodjaca as $u)
                                                            <option value="u:{{ $u->id }}">Ugovor — {{ optional($u->partner)->naziv ?? 'Partner #' . ($u->poslovni_partner_id ?? '') }}</option>
                                                            @foreach($u->aneksi as $ax)
                                                                <option value="a:{{ $ax->id }}">Aneks — {{ $ax->original_name ?? 'Aneks ' . $ax->id }}</option>
                                                            @endforeach
                                                        @endforeach
                                                </select>
                                        </div>
                                        @else
                                        <div class="alert alert-info">Nema dodatih dokumenata za ovu stavku. Uploadajte dokument prvo.</div>
                                        @endif

                                        @if(isset($dinamikaStavke) && $dinamikaStavke->count())
                                        <div class="mb-3">
                                                <label class="form-label">Izaberi pozicije iz dinamike</label>
                                                <div style="max-height:300px; overflow:auto; border:1px solid #eee; padding:8px;">
                                                        @foreach($dinamikaStavke as $ds)
                                                        <div class="form-check">
                                                                <input class="form-check-input tag-dinamika-checkbox" type="checkbox" value="{{ $ds->id }}" id="tag_ds_{{ $item->id }}_{{ $ds->id }}">
                                                                <label class="form-check-label" for="tag_ds_{{ $item->id }}_{{ $ds->id }}">
                                                                        @include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $ds, 'compact' => true])
                                                                        {{ $ds->sifra_ugovaranja ?? '-' }} — {{ Str::limit($ds->opis_radova, 80) }}
                                                                </label>
                                                        </div>
                                                        @endforeach
                                                </div>
                                        </div>
                                        @else
                                        <div class="alert alert-warning">Dinamika pozicije nisu dostupne na ovoj strani.</div>
                                        @endif
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                        <button type="button" class="btn btn-primary" id="tag_save_btn_{{ $item->id }}">Sačuvaj tagove</button>
                                    </div>
                                </div>
                            </div>
                        </div> -->

                <div class="col-12">
                    <label class="form-label"><small>Uputstvo za upravljanje (otpad)</small></label>
                    @php $hasUputstvo = (bool) optional($item->poslednjiUgovorPodizvodjac)->otpad; @endphp
                    <div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="items[{{ $index }}][uputstvo_upravljanje_otpadom_present]" id="uputstvo_yes{{ $item->id }}" value="1" {{ $hasUputstvo ? 'checked' : '' }}>
                            <label class="form-check-label" for="uputstvo_yes{{ $item->id }}">Da</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="items[{{ $index }}][uputstvo_upravljanje_otpadom_present]" id="uputstvo_no{{ $item->id }}" value="0" {{ !$hasUputstvo ? 'checked' : '' }}>
                            <label class="form-check-label" for="uputstvo_no{{ $item->id }}">Ne</label>
                        </div>
                    </div>
                </div>

                @php
                    $lastUgov = optional($item->poslednjiUgovorPodizvodjac);
                    $gar_bank_checked = $lastUgov && $lastUgov->bankarska_garancija ? 'checked' : '';
                    $gar_menica_checked = $lastUgov && $lastUgov->menica ? 'checked' : '';
                    $gar_avans_checked = $lastUgov && $lastUgov->avans ? 'checked' : '';
                    $gar_dobro_checked = $lastUgov && $lastUgov->dobro_izvrsenje_posla ? 'checked' : '';
                    $gar_garant_checked = $lastUgov && $lastUgov->garancija_garantni_rok ? 'checked' : '';
                    $gar_depozit_checked = $lastUgov && $lastUgov->depozit ? 'checked' : '';
                @endphp
                <div class="col-12">
                    <label class="form-label"><small>Tip garancije / instrumenta</small></label>
                    <div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input guarantee-type" type="radio" name="items[{{ $index }}][garancija][type]" id="garancija_bank{{ $item->id }}" value="bankarska_garancija" {{ $gar_bank_checked }}>
                            <label class="form-check-label" for="garancija_bank{{ $item->id }}">Bankarska garancija</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input guarantee-type" type="radio" name="items[{{ $index }}][garancija][type]" id="garancija_menica{{ $item->id }}" value="menica" {{ $gar_menica_checked }}>
                            <label class="form-check-label" for="garancija_menica{{ $item->id }}">Menična</label>
                        </div>
                    </div>
                </div>

                <div class="col-12 guarantee-subfields" style="display:none;">
                    <label class="form-label"><small>Podpolja garancije / instrumenta</small></label>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="items[{{ $index }}][garancija][avans]" id="gar_avans{{ $item->id }}" value="1" {{ $gar_avans_checked }}>
                        <label class="form-check-label" for="gar_avans{{ $item->id }}">Avans</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="items[{{ $index }}][garancija][dobro_izvrsenje_posla]" id="gar_dobro{{ $item->id }}" value="1" {{ $gar_dobro_checked }}>
                        <label class="form-check-label" for="gar_dobro{{ $item->id }}">Dobro izvršenje posla</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="items[{{ $index }}][garancija][garancija_otklanjanje_nedostataka]" id="gar_garant{{ $item->id }}" value="1" {{ $gar_garant_checked }}>
                        <label class="form-check-label" for="gar_garant{{ $item->id }}">Garancija za otklanjanje nedostataka u garantnom roku</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="items[{{ $index }}][garancija][depozit]" id="gar_depozit{{ $item->id }}" value="1" {{ $gar_depozit_checked }}>
                        <label class="form-check-label" for="gar_depozit{{ $item->id }}">Depozit</label>
                    </div>
                </div>

            </div>
            </div>

            {{-- Zakomentarisano za sada
            <div class="row g-3 px-3 pb-3">
                <div class="col-12">
                    <label class="form-label"><small>Dokument ugovora (PDF)</small></label>
                    <input type="file" name="items[{{ $index }}][ugovor]" id="modalUgFile{{ $item->id }}" class="form-control" accept=".pdf,application/pdf">
                </div>
            </div>
            --}}

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
      </div>
    </div>

    <script>
        window.confirmDelete = function(btn) {
            const url = btn?.dataset?.deleteUrl;
            if (!url) return;
            if (!confirm('Obrisati stavku plana? Ova akcija je nepovratna.')) return;
            const tokenMeta = document.querySelector('meta[name="csrf-token"]');
            const token = tokenMeta ? tokenMeta.getAttribute('content') : '';

            fetch(url, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(async res => {
                if (res.ok) {
                    // if server returned json {success:true} or redirect, reload
                    try { const j = await res.json(); } catch(e){/* ignore */ }
                    window.location.reload();
                } else {
                    let msg = 'Greška pri brisanju stavke.';
                    try { const j = await res.json(); msg = j?.error || msg; } catch(e){ }
                    alert(msg);
                }
            })
            .catch(() => {
                alert('Greška pri brisanju stavke (mreža). Pokušajte ponovo.');
            });
        };
    (function(){
        // Toggle display of guarantee subfields inside modal
        var bank = document.getElementById('garancija_bank{{ $item->id }}');
        var menica = document.getElementById('garancija_menica{{ $item->id }}');
        var sub = document.querySelector('#uploadContractModal{{ $item->id }} .guarantee-subfields');
        function toggle() {
            if (!sub) return;
            if ((bank && bank.checked) || (menica && menica.checked)) sub.style.display = '';
            else sub.style.display = 'none';
        }
        if (bank) bank.addEventListener('change', toggle);
        if (menica) menica.addEventListener('change', toggle);
        // initial
        setTimeout(toggle, 50);
    })();
    // Handler for modal "Dodaj i sačuvaj" to upload (if any) and save modal fields via AJAX
    document.addEventListener('DOMContentLoaded', function(){
        document.querySelectorAll('.btn-confirm-contract-modal').forEach(function(btn){
            btn.addEventListener('click', async function(e){
                const planIndex = btn.dataset.planIndex;
                const itemId = btn.dataset.itemId;
                const modalEl = document.getElementById('uploadContractModal' + itemId);
                if (!modalEl) return;

                // collect modal-scoped inputs (those named under items[planIndex])
                const fdForSave = new FormData();
                // include csrf
                fdForSave.append('_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
                // add modal_confirmed flag
                fdForSave.append('items[' + planIndex + '][modal_confirmed]', '1');

                // collect all inputs/selects/textareas within modal that start with items[
                modalEl.querySelectorAll('input[name^="items"][type!="file"], select[name^="items"], textarea[name^="items"]').forEach(function(inp){
                    fdForSave.append(inp.name, inp.value);
                });

                // Determine if there's a file/drive/url selected — if so, perform the upload first
                const selectedSource = modalEl.querySelector('input[name="items[' + planIndex + '][ugovor_source]"]:checked')?.value || modalEl.querySelector('input.ugovor-source:checked')?.value || 'upload';

                try {
                    if (selectedSource === 'upload') {
                        const fileInput = document.getElementById('modalUgFile' + itemId);
                        if (fileInput && fileInput.files && fileInput.files.length > 0) {
                            // upload files via existing endpoint
                            const fd = new FormData();
                            fd.append('_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
                            fd.append('type', 'ugovor');
                            // include modal fields as context
                            modalEl.querySelectorAll('input[name^="items"][type!="file"], select[name^="items"], textarea[name^="items"]').forEach(function(inp){ fd.append(inp.name, inp.value); });
                            for (let i=0;i<fileInput.files.length;i++) fd.append('documents[]', fileInput.files[i]);
                            fd.append('_ajax', '1');
                            const uploadRes = await fetch('{{ route('plan.files.upload', ['__ID__']) }}'.replace('__ID__', itemId), { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                            if (!uploadRes.ok) throw new Error('Upload failed');
                            await uploadRes.json().catch(()=>{});
                        }
                    } else if (selectedSource === 'drive') {
                        const driveId = document.getElementById('modalUgDriveId' + itemId)?.value;
                        if (driveId) {
                            const fd = new FormData(); fd.append('_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''); fd.append('type','ugovor'); fd.append('drive_file_id', driveId);
                            modalEl.querySelectorAll('input[name^="items"], select[name^="items"], textarea[name^="items"]').forEach(function(inp){ if (inp.type !== 'file') fd.append(inp.name, inp.value); });
                            fd.append('_ajax','1');
                            const uploadRes = await fetch('{{ route('plan.files.upload', ['__ID__']) }}'.replace('__ID__', itemId), { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                            if (!uploadRes.ok) throw new Error('Upload failed');
                            await uploadRes.json().catch(()=>{});
                        }
                    } else if (selectedSource === 'url') {
                        const urlVal = document.getElementById('modalUgUrl' + itemId)?.value;
                        if (urlVal) {
                            const fd = new FormData(); fd.append('_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''); fd.append('type','ugovor'); fd.append('file_url', urlVal);
                            modalEl.querySelectorAll('input[name^="items"], select[name^="items"], textarea[name^="items"]').forEach(function(inp){ if (inp.type !== 'file') fd.append(inp.name, inp.value); });
                            fd.append('_ajax','1');
                            const uploadRes = await fetch('{{ route('plan.files.upload', ['__ID__']) }}'.replace('__ID__', itemId), { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                            if (!uploadRes.ok) throw new Error('Upload failed');
                            await uploadRes.json().catch(()=>{});
                        }
                    }

                    // After successful upload (or if no upload needed), save modal fields via AJAX to main store
                    fdForSave.append('_ajax', '1');
                    const saveRes = await fetch('{{ route('plan-ugovaranja.store') }}', { method: 'POST', credentials: 'same-origin', body: fdForSave, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!saveRes.ok) throw new Error('Save failed');
                    await saveRes.json().catch(()=>{});

                    // close modal and reload to show changes
                    try { var bs = bootstrap.Modal.getInstance(modalEl); if (bs) bs.hide(); } catch(err){}
                    window.location.reload();
                } catch (err) {
                    console.error(err);
                    alert('Greška pri čuvanju/modalu. Pokušajte ponovo.');
                }
            });
        });
    });
    // Modal upload handlers (upload / drive id / url)
    document.addEventListener('DOMContentLoaded', function(){
        // show/hide fields based on selected source
        document.querySelectorAll('#uploadContractModal{{ $item->id }} .ugovor-source').forEach(function(rad){
            rad.addEventListener('change', function(e){
                const suffix = '{{ $item->id }}';
                const uploadEl = document.getElementById('ugovor_upload_field_' + suffix);
                const driveEl = document.getElementById('ugovor_drive_field_' + suffix);
                const urlEl = document.getElementById('ugovor_url_field_' + suffix);
                if (!uploadEl || !driveEl || !urlEl) return;
                if (e.target.value === 'upload') { uploadEl.style.display=''; driveEl.style.display='none'; urlEl.style.display='none'; }
                if (e.target.value === 'drive') { uploadEl.style.display='none'; driveEl.style.display=''; urlEl.style.display='none'; }
                if (e.target.value === 'url') { uploadEl.style.display='none'; driveEl.style.display='none'; urlEl.style.display=''; }
            });
        });

        document.querySelectorAll('.btn-upload-ugovor-modal').forEach(function(btn){
            btn.addEventListener('click', async function(){
        // Tag Dinamika save handler
        document.getElementById('tag_save_btn_{{ $item->id }}')?.addEventListener('click', async function(){
            const docSel = document.getElementById('tag_doc_select_{{ $item->id }}');
            if (!docSel || !docSel.value) { alert('Izaberite dokument.'); return; }
            const checkboxes = document.querySelectorAll('#tagDinamikaModal{{ $item->id }} .tag-dinamika-checkbox:checked');
            const ids = Array.from(checkboxes).map(c => c.value);
            if (ids.length === 0) { if (!confirm('Da li želite da sačuvate bez izabranih pozicija?')) return; }
            const fd = new FormData();
            fd.append('_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'');
            fd.append('document_id', docSel.value);
            ids.forEach(i => fd.append('dinamika_ids[]', i));
            try {
                const res = await fetch('{{ route('plan.podugovaranja.tag', [$project->id]) }}', { method: 'POST', body: fd, credentials: 'same-origin' });
                if (!res.ok) throw new Error('Server error');
                // close modal and reload
                const modalEl = document.getElementById('tagDinamikaModal{{ $item->id }}');
                try { bootstrap.Modal.getInstance(modalEl)?.hide(); } catch(e){}
                location.reload();
            } catch (e) { console.error(e); alert('Greška pri čuvanju tagova.'); }
        });
                const itemId = btn.dataset.itemId;
                const modal = document.getElementById('uploadContractModal' + itemId);
                if (!modal) return;
                // find selected source
                const sel = modal.querySelector('input[name="items[{{ $index }}][ugovor_source]"]:checked') || modal.querySelector('input.ugovor-source:checked');
                const source = sel ? sel.value : 'upload';
                const fd = new FormData();
                fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
                fd.append('type', 'ugovor');

                // include modal inputs under items[...] so backend can map
                modal.querySelectorAll('input[name^="items"][type!="file"], select[name^="items"], textarea[name^="items"]').forEach(function(inp){
                    fd.append(inp.name, inp.value);
                });

                if (source === 'upload') {
                    const fileInput = document.getElementById('modalUgFile' + itemId);
                    if (!fileInput || !fileInput.files || fileInput.files.length === 0) { alert('Odaberite fajl za upload.'); return; }
                    for (let i=0;i<fileInput.files.length;i++) fd.append('documents[]', fileInput.files[i]);
                } else if (source === 'drive') {
                    const driveId = document.getElementById('modalUgDriveId' + itemId)?.value;
                    if (!driveId) { alert('Unesite Google file id.'); return; }
                    fd.append('drive_file_id', driveId);
                } else if (source === 'url') {
                    const urlVal = document.getElementById('modalUgUrl' + itemId)?.value;
                    if (!urlVal) { alert('Unesite URL.'); return; }
                    fd.append('file_url', urlVal);
                }

                fd.append('_ajax', '1');

                btn.disabled = true; const orig = btn.innerHTML; btn.innerHTML = 'Učitavanje...';
                try {
                    const res = await fetch('{{ route('plan.files.upload', ['__ID__']) }}'.replace('__ID__', itemId), {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: fd,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) throw new Error('Upload failed');
                    await res.json().catch(()=>{});
                    window.location.reload();
                } catch (err) {
                    console.error(err);
                    alert('Greška pri uploadu ugovora.');
                } finally { btn.disabled = false; btn.innerHTML = orig; }
            });
        });
    });
    // Inline upload handlers for "Potvrdi" buttons — sends a minimal items payload to store()
// document.addEventListener('DOMContentLoaded', function(){
//     document.querySelectorAll('.btn-upload-ugovor').forEach(function(btn){
//         btn.addEventListener('click', async function(){
//             const td = btn.closest('td');
//             const input = td.querySelector('input[type=file]');
//             const status = td.querySelector('.upload-status');
//             if (!input || !input.files || input.files.length === 0) {
//                 alert('Odaberite fajl pre potvrde.');
//                 return;
//             }
//             const file = input.files[0];
//             const row = btn.closest('tr.card-row');
//             const planIdInput = row ? row.querySelector(\"input[name*='[plan_id]']\") : null;
//             const planId = planIdInput ? planIdInput.value : null;
//             if (!planId) {
//                 alert('Plan ID nije pronađen. Sačuvajte stavku pre upload-a.');
//                 return;
//             }

//             const formData = new FormData();
//             formData.append('project_id', '{{ $project->id ?? '' }}');
//             formData.append('items[0][plan_id]', planId);
//             formData.append('items[0][ugovor]', file);

//             const koop = row ? row.querySelector(\"input[name*='[kooperant]']\") : null;
//             if (koop && koop.value) formData.append('items[0][kooperant]', koop.value);
//             const vred = row ? row.querySelector(\"input[name*='[vrednost_radova]']\") : null;
//             if (vred && vred.value) formData.append('items[0][vrednost_radova]', vred.value);

//             const tokenMeta = document.querySelector('meta[name=\"csrf-token\"]');
//             if (tokenMeta) formData.append('_token', tokenMeta.getAttribute('content'));

//             btn.disabled = true;
//             const origText = btn.innerText;
//             btn.innerText = 'Učitavanje...';
//             if (status) status.textContent = 'Učitavanje...';

//                 try {
//                     const res = await fetch('{{ route('plan-ugovaranja.store') }}', {
//                         method: 'POST',
//                         headers: { 'X-Requested-With': 'XMLHttpRequest' },
//                         body: formData,
//                         credentials: 'same-origin'
//                     });

//                     const ct = res.headers.get('content-type') || '';
//                     let data = null;
//                     if (ct.includes('application/json')) data = await res.json();

//                     if (res.ok) {
//                         if (status) status.textContent = 'Uspelo';
//                         window.location.reload();
//                     } else {
//                         const msg = (data && (data.error || data.message)) || 'Greška pri uploadu.';
//                         alert(msg);
//                         if (status) status.textContent = 'Greška';
//                     }
//                     } catch (err) {
//                         console.error(err);
//                         alert('Greška pri slanju zahteva. Proverite konekciju.');
//                         if (status) status.textContent = 'Greška';
//                     } finally {
//                         btn.disabled = false;
//                         btn.innerText = origText;
//                     }
//                 });
//             });
//         });
    </script>

    <script>
    // Delegated fallback: handle modal Upload / Confirm actions if other handlers didn't attach
    document.addEventListener('click', async function(e){
        const uploadBtn = e.target.closest('.btn-upload-ugovor-modal');
        const confirmBtn = e.target.closest('.btn-confirm-contract-modal');
        if (!uploadBtn && !confirmBtn) return;

        e.preventDefault();
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        if (uploadBtn) {
            // reuse existing upload logic: trigger click on the element's handler if present, else run fallback
            try { uploadBtn.disabled = true; uploadBtn.innerText = 'Učitavanje...'; } catch(e){}
            const itemId = uploadBtn.dataset.itemId;
            const modal = document.getElementById('uploadContractModal' + itemId);
            if (!modal) return alert('Modal nije pronađen.');
            const sel = modal.querySelector('input[name^="items"][name$="[ugovor_source]"]:checked') || modal.querySelector('input.ugovor-source:checked');
            const source = sel ? sel.value : 'upload';
            const fd = new FormData(); fd.append('_token', csrf); fd.append('type','ugovor');
            modal.querySelectorAll('input[name^="items"][type!="file"], select[name^="items"], textarea[name^="items"]').forEach(i=>fd.append(i.name, i.value));

            if (source === 'upload') {
                const fileInput = document.getElementById('modalUgFile' + itemId);
                if (!fileInput || !fileInput.files || fileInput.files.length === 0) { alert('Odaberite fajl za upload.'); uploadBtn.disabled=false; uploadBtn.innerText='Upload ugovor'; return; }
                for (let i=0;i<fileInput.files.length;i++) fd.append('documents[]', fileInput.files[i]);
            } else if (source === 'drive') {
                const driveId = document.getElementById('modalUgDriveId' + itemId)?.value; if (!driveId) { alert('Unesite Drive ID.'); uploadBtn.disabled=false; uploadBtn.innerText='Upload ugovor'; return; } fd.append('drive_file_id', driveId);
            } else if (source === 'url') {
                const urlVal = document.getElementById('modalUgUrl' + itemId)?.value; if (!urlVal) { alert('Unesite URL.'); uploadBtn.disabled=false; uploadBtn.innerText='Upload ugovor'; return; } fd.append('file_url', urlVal);
            }
            fd.append('_ajax','1');
            try {
                const res = await fetch('{{ route('plan.files.upload', ['__ID__']) }}'.replace('__ID__', itemId), { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) throw new Error('Upload failed');
                await res.json().catch(()=>{});
                window.location.reload();
            } catch(err){ console.error(err); alert('Greška pri uploadu.'); } finally { try{ uploadBtn.disabled=false; uploadBtn.innerText='Upload ugovor'; } catch(e){} }
            return;
        }

        if (confirmBtn) {
            try { confirmBtn.disabled = true; confirmBtn.innerText = 'Sačuvavanje...'; } catch(e){}
            const planIndex = confirmBtn.dataset.planIndex;
            const itemId = confirmBtn.dataset.itemId;
            const modal = document.getElementById('uploadContractModal' + itemId);
            if (!modal) return alert('Modal nije pronađen.');

            const selectedSource = modal.querySelector('input[name="items[' + planIndex + '][ugovor_source]"]:checked')?.value || modal.querySelector('input.ugovor-source:checked')?.value || 'upload';

            try {
                // perform upload if needed
                if (selectedSource !== 'none') {
                    const fd = new FormData(); fd.append('_token', csrf); fd.append('type','ugovor');
                    modal.querySelectorAll('input[name^="items"][type!="file"], select[name^="items"], textarea[name^="items"]').forEach(i=>fd.append(i.name, i.value));
                    if (selectedSource === 'upload') {
                        const fileInput = document.getElementById('modalUgFile' + itemId);
                        if (fileInput && fileInput.files && fileInput.files.length>0) for (let i=0;i<fileInput.files.length;i++) fd.append('documents[]', fileInput.files[i]);
                    } else if (selectedSource === 'drive') {
                        const driveId = document.getElementById('modalUgDriveId' + itemId)?.value; if (driveId) fd.append('drive_file_id', driveId);
                    } else if (selectedSource === 'url') {
                        const urlVal = document.getElementById('modalUgUrl' + itemId)?.value; if (urlVal) fd.append('file_url', urlVal);
                    }
                    fd.append('_ajax','1');
                    const upRes = await fetch('{{ route('plan.files.upload', ['__ID__']) }}'.replace('__ID__', itemId), { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!upRes.ok) throw new Error('Upload failed');
                    await upRes.json().catch(()=>{});
                }

                // save modal fields
                const saveFd = new FormData(); saveFd.append('_token', csrf); saveFd.append('items[' + planIndex + '][modal_confirmed]', '1');
                modal.querySelectorAll('input[name^="items"][type!="file"], select[name^="items"], textarea[name^="items"]').forEach(i=>saveFd.append(i.name, i.value));
                saveFd.append('_ajax','1');
                const saveRes = await fetch('{{ route('plan-ugovaranja.store') }}', { method: 'POST', credentials: 'same-origin', body: saveFd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!saveRes.ok) throw new Error('Save failed');
                await saveRes.json().catch(()=>{});

                try { var bs = bootstrap.Modal.getInstance(modal); if (bs) bs.hide(); } catch(e){}
                window.location.reload();
            } catch(err) { console.error(err); alert('Greška pri čuvanju.'); } finally { try{ confirmBtn.disabled=false; confirmBtn.innerText='Dodaj i sačuvaj (Sačuvaj na vrhu stranice)'; } catch(e){} }
        }
    });
    </script>
