@php
    $defaultKurs = (float) ($avansExcelDefaults['kurs_eur_rsd'] ?? config('situacija-obracun.default_kurs_eur_rsd', 117.0));
    $defaultAvansRsd = $avansExcelDefaults['avans_uplacen_rsd'] ?? null;
    $defaultAvansKurs = $avansExcelDefaults['avans_kurs'] ?? $defaultKurs;
    $drivePath = $project->situacija_obracun_drive_path ?? null;
    $excelOtvoren = $errors->has('rekapitulacija');
@endphp

<div class="accordion mb-3" id="excelObracunAccordion">
    <div class="accordion-item border-primary">
        <h2 class="accordion-header">
            <button class="accordion-button py-2 {{ $excelOtvoren ? '' : 'collapsed' }}" type="button"
                    data-bs-toggle="collapse" data-bs-target="#excelObracunBody"
                    aria-expanded="{{ $excelOtvoren ? 'true' : 'false' }}">
                <span>Excel obračun situacija (Structura)</span>
                @if($drivePath)
                    <span class="small text-muted ms-2 fw-normal">Drive: {{ $drivePath }}</span>
                @endif
            </button>
        </h2>
        <div id="excelObracunBody" class="accordion-collapse collapse {{ $excelOtvoren ? 'show' : '' }}"
             data-bs-parent="#excelObracunAccordion">
            <div class="accordion-body">
                @include('situacija.izlazna.partials.obracun-excel-uputstvo')

                @include('situacija.izlazna.partials.rekapitulacija-redovi-form', [
                    'project' => $project,
                    'ugovor' => $ugovor ?? null,
                    'ugovorGrupeRadova' => $ugovorGrupeRadova ?? collect(),
                    'obracunSaldo' => $obracunSaldo ?? null,
                ])

                <form action="{{ route('situacija-izlazna.export-obracun-excel', $project) }}" method="POST" class="row g-2 align-items-end mt-2">
                    @csrf
                    @if($ugovor ?? null)
                        <input type="hidden" name="ugovor_investitor_id" value="{{ $ugovor->id }}">
                    @endif
                    <div class="col-md-2">
                        <label class="form-label small mb-0">Kurs EUR→RSD</label>
                        <input type="number" step="0.0001" name="kurs_eur_rsd" class="form-control form-control-sm"
                               value="{{ old('kurs_eur_rsd', $defaultKurs) }}" required>
                        <div class="form-text">D49 — kurs ove situacije</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-0">Uplaćen avans (RSD)</label>
                        <input type="number" step="0.01" name="avans_uplacen_rsd" class="form-control form-control-sm"
                               value="{{ old('avans_uplacen_rsd', $defaultAvansRsd) }}"
                               placeholder="Automatski sa avansne situacije">
                        <div class="form-text">M12 — sa avansnog računa</div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-0">Kurs pri avansu</label>
                        <input type="number" step="0.0001" name="avans_kurs" class="form-control form-control-sm"
                               value="{{ old('avans_kurs', $defaultAvansKurs) }}"
                               placeholder="Kao EUR→RSD">
                        <div class="form-text">N12 — odbitak avansa u RSD</div>
                    </div>
                    <div class="col-md-5 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-sm btn-outline-primary">
                            Preuzmi Excel
                        </button>
                        <button type="submit" name="sync_drive" value="1" class="btn btn-sm btn-primary"
                                @if(empty($project->google_refresh_token)) disabled title="Projekat nema Drive autorizaciju" @endif>
                            Ažuriraj na Drive-u
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
