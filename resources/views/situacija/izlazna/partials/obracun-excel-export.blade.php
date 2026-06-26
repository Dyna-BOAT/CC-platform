@php
    $defaultKurs = (float) ($avansExcelDefaults['kurs_eur_rsd'] ?? config('situacija-obracun.default_kurs_eur_rsd', 117.0));
    $defaultAvansRsd = $avansExcelDefaults['avans_uplacen_rsd'] ?? null;
    $defaultAvansKurs = $avansExcelDefaults['avans_kurs'] ?? $defaultKurs;
    $drivePath = $project->situacija_obracun_drive_path ?? null;
@endphp

<div class="card mb-3 border-primary">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <h5 class="mb-0">Excel obračun situacija (Structura)</h5>
            @if($drivePath)
                <span class="small text-muted">Drive: <code>{{ $drivePath }}</code></span>
            @endif
        </div>

        @include('situacija.izlazna.partials.obracun-excel-uputstvo')

        @include('situacija.izlazna.partials.rekapitulacija-redovi-form', [
            'project' => $project,
            'ugovor' => $ugovor ?? null,
            'ugovorGrupeRadova' => $ugovorGrupeRadova ?? collect(),
            'obracunSaldo' => $obracunSaldo ?? null,
        ])

        <p class="small text-muted mb-2">
            Stavke rekapitulacije (naziv + iznos) unose se uz svaku <strong>privremenu</strong> ili <strong>konačnu</strong> situaciju pri dodavanju/izmeni računa.
            Excel obračun po situaciji automatski se snima na Drive; link je u koloni „Excel obračun“ na listi.
        </p>

        <form action="{{ route('situacija-izlazna.export-obracun-excel', $project) }}" method="POST" class="row g-2 align-items-end mt-2">
            @csrf
            @if($ugovor ?? null)
                <input type="hidden" name="ugovor_investitor_id" value="{{ $ugovor->id }}">
            @endif
            <div class="col-md-2">
                <label class="form-label small mb-0">Kurs EUR→RSD</label>
                <input type="number" step="0.0001" name="kurs_eur_rsd" class="form-control form-control-sm"
                       value="{{ old('kurs_eur_rsd', $defaultKurs) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-0">Uplaćen avans (RSD)</label>
                <input type="number" step="0.01" name="avans_uplacen_rsd" class="form-control form-control-sm"
                       value="{{ old('avans_uplacen_rsd', $defaultAvansRsd) }}"
                       placeholder="Automatski sa avansne situacije">
                <div class="form-text">Iz avansne situacije (vrednost × kurs NBS). Ručno samo ako treba ispravka.</div>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">Kurs pri avansu</label>
                <input type="number" step="0.0001" name="avans_kurs" class="form-control form-control-sm"
                       value="{{ old('avans_kurs', $defaultAvansKurs) }}"
                       placeholder="Kao EUR→RSD">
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
