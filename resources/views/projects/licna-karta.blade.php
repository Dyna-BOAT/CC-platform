@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">🪪 Lična karta projekta — {{ $project->name }}</h3>
            <div class="text-muted small">
                Pregled ključnih informacija + sekcije za dopunu (po šablonu).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">
                ← Nazad na projekat
            </a>
        </div>
    </div>

    @if(($canViewTep0 ?? false) && !empty($tep0FromTender) && $project->tender)
    <div class="alert alert-info py-2 small mb-0">
        <i class="bi bi-info-circle"></i> Sekcija <strong>TEP 0</strong> je preuzeta sa povezanog tendera (lista tendera). Ažuriranje na tenderu ponovo osvežava ove vrednosti pri otvaranju lične karte.
        @if($project->tender->tep0_updated_at)
            <br>Na tenderu uneto:
            <strong>{{ $project->tender->tep0UpdatedBy?->name ?? 'Nepoznat korisnik' }}</strong>,
            {{ $project->tender->tep0_updated_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}.
        @endif
    </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ route('projects.licna-karta.save', $project) }}">
        @csrf
        @method('PUT')

    <div class="card">
        <div class="card-header bg-light">
            <strong>Lična karta projekta</strong>
        </div>
        <div class="card-body p-0">
            <table class="table table-bordered mb-0 align-middle">
                <tbody>
                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Osnovni podaci</td>
                    </tr>
                    <tr>
                        <td style="width: 35%;" class="fw-semibold text-muted">Naziv projekta</td>
                        <td>
                            <textarea name="op_naziv_projekta" class="form-control form-control-sm" rows="3">{{ old('op_naziv_projekta', $project->name ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Lokacija</td>
                        <td>
                            <textarea name="op_lokacija" class="form-control form-control-sm" rows="2">{{ old('op_lokacija', $lokacijaDefault ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Investitor / Naručilac</td>
                        <td>
                            <textarea name="op_investitor_narucilac" class="form-control form-control-sm" rows="3">{{ old('op_investitor_narucilac', $investitorDefault ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Izvođač radova</td>
                        <td>
                            <textarea name="op_izvodjac_radova" class="form-control form-control-sm" rows="2">{{ old('op_izvodjac_radova', $project->izvodjac_radova ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Projektant</td>
                        <td>
                            <textarea name="op_projektant" class="form-control form-control-sm" rows="2">{{ old('op_projektant', $project->projektant ?? '') }}</textarea>
                        </td>
                    </tr>

                    @include('projects.partials.licna-karta-ugovorna-dokumentacija')

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Projektna dokumentacija – Ugovorna</td>
                    </tr>
                    <tr>
                        <td style="width: 35%;" class="fw-semibold text-muted">Stadijum i datumi dobijanja projektne dokumentacije</td>
                        <td>
                            <textarea name="pd_stadijum_i_datumi" class="form-control form-control-sm" rows="2">{{ old('pd_stadijum_i_datumi', $licnaKarta->pd_stadijum_i_datumi ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Status PZI</td>
                        <td>
                            <textarea name="pd_status_pzi" class="form-control form-control-sm" rows="2">{{ old('pd_status_pzi', $licnaKarta->pd_status_pzi ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Razrada projekta – za šta je potrebna</td>
                        <td>
                            <textarea name="pd_razrada_projekta" class="form-control form-control-sm" rows="2">{{ old('pd_razrada_projekta', $licnaKarta->pd_razrada_projekta ?? '') }}</textarea>
                        </td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Odobrenja projektne dokumentacije i građevinske dozvole</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Građevinska dozvola</td>
                        <td>
                            @php
                                $gdDrive = $gradjevinskaDozvolaDrive ?? ['folders' => [], 'files' => []];
                                $gdFiles = $gdDrive['files'] ?? [];
                                $gdFolders = $gdDrive['folders'] ?? [];
                            @endphp
                            @if(count($gdFiles) > 0)
                                <div class="d-flex flex-column gap-1 mb-2">
                                    @foreach($gdFiles as $gdFile)
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <a href="{{ $gdFile['view_url'] }}"
                                               target="_blank"
                                               rel="noopener"
                                               class="fw-semibold text-decoration-none">
                                                📄 {{ $gdFile['name'] }}
                                            </a>
                                            <a href="{{ $gdFile['drive_url'] }}"
                                               target="_blank"
                                               rel="noopener"
                                               class="small">Pregled na Drive-u</a>
                                        </div>
                                    @endforeach
                                </div>
                            @elseif(count($gdFolders) > 0)
                                <div class="text-muted small mb-2">U folderu na Drive-u trenutno nema fajla.</div>
                            @endif
                            @if(count($gdFolders) > 0)
                                <div class="mb-2 d-flex flex-wrap gap-2">
                                    @foreach($gdFolders as $gdFolder)
                                        <a href="{{ $gdFolder['app_url'] }}"
                                           class="btn btn-sm btn-outline-secondary"
                                           title="{{ $gdFolder['path'] }}">
                                            Folder u dokumentaciji
                                        </a>
                                        <a href="{{ $gdFolder['drive_url'] }}"
                                           target="_blank"
                                           rel="noopener"
                                           class="btn btn-sm btn-outline-secondary"
                                           title="{{ $gdFolder['path'] }}">
                                            Folder na Drive-u
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            <textarea name="odobrenja_gradjevinska_dozvola" class="form-control form-control-sm" rows="2" placeholder="Napomena / broj dozvole…">{{ old('odobrenja_gradjevinska_dozvola', $licnaKarta->odobrenja_gradjevinska_dozvola ?? '') }}</textarea>
                        </td>
                    </tr>

                    @if($canViewTep0 ?? \App\Support\TenderTep0Access::canView(auth()->user()))
                    <tr class="table-info">
                        <td colspan="2">
                            <span class="fw-bold">TEP 0</span>
                            <span class="text-muted small ms-2">Tender Execution Plan – verzija 0</span>
                            @if(!empty($tep0FromTender) && $project->tender?->tep0_updated_at)
                                <div class="text-muted small fw-normal mt-1">
                                    Izvor (tender): {{ $project->tender->tep0UpdatedBy?->name ?? '—' }},
                                    {{ $project->tender->tep0_updated_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                                </div>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Osnovni parametri (ponuda)</td>
                        <td>
                            <textarea name="tep0_osnovni_parametri" class="form-control form-control-sm" rows="2">{{ old('tep0_osnovni_parametri', $licnaKarta->tep0_osnovni_parametri ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Očekivani prihod po TEP-u (EUR)</td>
                        <td>
                            <textarea name="tep0_ocekivani_prihod" class="form-control form-control-sm" rows="2">{{ old('tep0_ocekivani_prihod', $licnaKarta->tep0_ocekivani_prihod ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Očekivani trošak (EUR)</td>
                        <td>
                            <textarea name="tep0_ocekivani_trosak" class="form-control form-control-sm" rows="2">{{ old('tep0_ocekivani_trosak', $licnaKarta->tep0_ocekivani_trosak ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Planirani pokazatelji po TEP-u (profit/rizik/ukupno)</td>
                        <td>
                            <textarea name="tep0_planirani_pokazatelji" class="form-control form-control-sm" rows="2">{{ old('tep0_planirani_pokazatelji', $licnaKarta->tep0_planirani_pokazatelji ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Definisani opšti trošak gradilišta (% od ugovorene vrednosti)</td>
                        <td>
                            <textarea name="tep0_opsti_trosak_gradilista" class="form-control form-control-sm" rows="2">{{ old('tep0_opsti_trosak_gradilista', $licnaKarta->tep0_opsti_trosak_gradilista ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">FI % (obrada / izlazna ponuda)</td>
                        <td>
                            <input type="number" name="tep0_marza_percent" class="form-control form-control-sm"
                                   min="0" max="1000" step="1" inputmode="numeric"
                                   value="{{ old('tep0_marza_percent', ($licnaKarta?->tep0_marza_percent !== null && $licnaKarta?->tep0_marza_percent !== '') ? (int) round((float) $licnaKarta->tep0_marza_percent) : '') }}">
                        </td>
                    </tr>
                    @endif

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Korektivne mere</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Dinamika i rokovi završetka radova</td>
                        <td>
                            <textarea name="kor_dinamika_i_rokovi" class="form-control form-control-sm" rows="2">{{ old('kor_dinamika_i_rokovi', $licnaKarta->kor_dinamika_i_rokovi ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Trenutni i potencijalni rizici i potrebne korektivne mere</td>
                        <td>
                            <textarea name="kor_rizici_i_korektivne" class="form-control form-control-sm" rows="2">{{ old('kor_rizici_i_korektivne', $licnaKarta->kor_rizici_i_korektivne ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Plan realizacija i troškova</td>
                        <td>
                            <textarea name="kor_plan_realizacija_i_troskova" class="form-control form-control-sm" rows="2">{{ old('kor_plan_realizacija_i_troskova', $licnaKarta->kor_plan_realizacija_i_troskova ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Cash-flow</td>
                        <td>
                            <textarea name="kor_cash_flow" class="form-control form-control-sm" rows="2">{{ old('kor_cash_flow', $licnaKarta->kor_cash_flow ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Međurokovi definisani ugovorom (npr. fasada/instalacije/zanatski)</td>
                        <td>
                            <textarea name="kor_medjurokovi" class="form-control form-control-sm" rows="3">{{ old('kor_medjurokovi', $licnaKarta->kor_medjurokovi ?? '') }}</textarea>
                        </td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Elementi koji mogu uticati na poboljšanje poslovnog rezultata</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Korekcija tehnologije</td>
                        <td>
                            <textarea name="elem_korekcija_tehnologije" class="form-control form-control-sm" rows="2">{{ old('elem_korekcija_tehnologije', $licnaKarta->elem_korekcija_tehnologije ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Izmena materijalizacije</td>
                        <td>
                            <textarea name="elem_izmena_materijalizacije" class="form-control form-control-sm" rows="2">{{ old('elem_izmena_materijalizacije', $licnaKarta->elem_izmena_materijalizacije ?? '') }}</textarea>
                        </td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Stanje radova</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Stanje bezbednosti, zdravlja i okoline na radovima</td>
                        <td>
                            <textarea name="stanje_bzo" class="form-control form-control-sm" rows="2">{{ old('stanje_bzo', $licnaKarta->stanje_bzo ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Kontrola kvaliteta izvođenja radova</td>
                        <td>
                            <textarea name="stanje_kontrola_kvaliteta" class="form-control form-control-sm" rows="2">{{ old('stanje_kontrola_kvaliteta', $licnaKarta->stanje_kontrola_kvaliteta ?? '') }}</textarea>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Dinamika radova: planirano i izvršeno</td>
                        <td>
                            <textarea name="stanje_dinamika_planirano_izvrseno" class="form-control form-control-sm" rows="2">{{ old('stanje_dinamika_planirano_izvrseno', $licnaKarta->stanje_dinamika_planirano_izvrseno ?? '') }}</textarea>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
        </div>
    </div>
</form>
</div>
@endsection

