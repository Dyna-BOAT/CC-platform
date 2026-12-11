@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<style>
    .contract-page-header{background:linear-gradient(135deg,#fff,#e7eef4);border:1px solid #d5e0e8;border-radius:14px;padding:1.15rem 1.25rem;box-shadow:0 4px 16px #18354f12}
    .contract-page-header h4{color:#263b4d}
    .contract-stat{display:inline-flex;align-items:center;gap:.35rem;background:#fff;border:1px solid #cfdae3;border-radius:999px;padding:.35rem .7rem;color:#425a6e;font-size:.82rem}
    .contract-entry-card,.contract-list-card{border:0;border-radius:14px;box-shadow:0 4px 18px #18354f14;overflow:hidden}
    .contract-entry-card>.card-body,.contract-list-card>.card-body{padding:1.15rem}
    .contract-panel-title{margin:-1.15rem -1.15rem 1rem;padding:1rem 1.15rem;background:#dbe4ec;color:#263b4d;border-bottom:1px solid #c9d5df}
    #uploadForm .form-label{font-weight:600;color:#3d5569;margin-bottom:.35rem}
    #uploadForm hr{border-color:#cbd7e0;opacity:1}
    #uploadForm h6{background:#eef3f6;color:#263b4d;border-left:4px solid #56758e;border-radius:5px;padding:.65rem .75rem;font-weight:700}
    #bez_plana_odobrena_select{border-color:#9fb2c2;background:#fbfdff}
    .plan-pick{border-color:#c6d2dc!important;border-radius:8px!important;background:#fff!important}
    .plan-pick:hover,.plan-pick.active{background:#e5edf3!important;border-color:#56758e!important;color:#263b4d!important}
    #uploadForm input[type="file"]{padding:.75rem;border:2px dashed #9fb2c2;background:#f6f9fb}
    #uploadBtn{min-width:170px;padding:.6rem 1rem}
    .contract-document-card{border:1px solid #d7e1e8!important;border-radius:11px!important;overflow:hidden}
    .contract-document-card>.card-header{background:#edf3f7!important;padding:.9rem 1rem}
    .contract-document-card>.card-body{padding:.85rem 1rem}
    .ugovor-actions{min-height:34px}
    .ugovor-action-form{display:inline-flex;align-items:center;margin:0}
    .ugovor-action-btn{display:inline-flex;align-items:center;justify-content:center;gap:.25rem;min-height:32px;line-height:1.15;padding:.3rem .55rem;white-space:nowrap;box-sizing:border-box;vertical-align:middle;font-size:.82rem}
    .ugovor-action-btn i{line-height:1}
    @media(min-width:1200px){.contract-entry-sticky{position:sticky;top:12px}}
    @media(max-width:767.98px){
        .contract-page-header{padding:.9rem}
        .contract-page-actions{width:100%}
        .contract-page-actions .btn{flex:1 1 100%;text-align:left}
        .ugovor-actions{display:grid!important;grid-template-columns:1fr 1fr}
        .ugovor-actions .ugovor-action-btn,.ugovor-actions .ugovor-action-form{width:100%}
    }
</style>
<div class="{{ ($uiMenuTemplateCode ?? 'level_2') === 'level_2' ? 'container-fluid px-3 px-lg-4' : 'container' }} py-4">
    <div class="contract-page-header d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <div class="small text-muted mb-1"><i class="bi bi-building me-1"></i>{{ $project->name }}</div>
            <h4 class="mb-2"><i class="bi bi-file-earmark-text me-2"></i>Ažuriranje ugovaranja</h4>
            <div class="d-flex flex-wrap gap-2">
                <span class="contract-stat"><i class="bi bi-files"></i> {{ $documents->count() }} ugovora</span>
                <span class="contract-stat"><i class="bi bi-check2-circle"></i> Odobrena ponuda je obavezna</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 contract-page-actions">
            <a href="{{ route('plan.podugovaranja.azuriranje.export', $project->id) }}" class="btn btn-success">
                <i class="bi bi-file-earmark-excel"></i> Export u Excel
            </a>
            <a href="{{ route('plan.podugovaranja.plan', $project->id) }}" class="btn btn-outline-dark"><i class="bi bi-diagram-3 me-1"></i> Plan po fazama</a>
            <a href="{{ route('plan.odobrena-ponuda.index', $project->id) }}" class="btn btn-outline-primary"><i class="bi bi-calendar-check me-1"></i> Ponuda i dinamika</a>
            {{-- <a href="{{ route('projects.show', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na projekat</a> --}}
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card mb-3 contract-entry-card contract-entry-sticky">
                <div class="card-body">
                    <div class="contract-panel-title d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <h5 class="card-title mb-0"><i class="bi bi-plus-circle me-2"></i>Novi ugovor</h5>
                        <span class="badge bg-secondary" id="modeBadge">Režim: Ugovor</span>
                    </div>
                    <div class="mt-2 d-flex flex-wrap gap-2 small">
                        <span class="badge bg-light text-dark border" id="selectedPlanBadge">Stavka plana: —</span>
                        <span class="badge bg-light text-dark border" id="selectedOdobrenaBadge">Odobrena ponuda: —</span>
                        <span class="badge bg-light text-dark border" id="selectedKooperantBadge">Kooperant: —</span>
                    </div>
                    <div class="alert alert-info py-2">
                        Izaberite <strong>odobrenu ponudu</strong> i priložite ugovor.
                        Stavka plana je <strong>opciona</strong> — ako nije izabrana, kreira se nova.
                        Stavke dinamike možete dodati kasnije na
                        <a href="{{ route('plan.odobrena-ponuda.index', $project->id) }}">Odobrena ponuda i dinamika</a>.
                        <br>
                        <span class="text-muted">Aneks se dodaje kroz dugme <strong>Dodaj aneks</strong> na listi ugovora.</span>
                    </div>
                    <form id="uploadForm" method="POST" action="{{ route('plan.podugovaranja.upload', $project->id) }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="type" id="doc_type" value="ugovor" />
                        <input type="hidden" name="ponuda_dokument_id" id="ponuda_dokument_id" value="">
                        <input type="hidden" name="plan_odobrena_file_id" id="plan_odobrena_file_id" value="">
                        <div class="mb-2">
                            <div class="small text-muted">Tip dokumenta: <strong>Ugovor</strong></div>
                        </div>
                        <div id="bez_plana_block" class="mb-2">
                            <label class="form-label">Odobrena ponuda <span class="text-danger">*</span></label>
                            <input type="search" id="bez_plana_search" class="form-control mb-2" placeholder="Pretraži po partneru, kategoriji, PD #..." autocomplete="off">
                            @php
                                $imaOdobreneListe = (isset($odobrenePonudeSaSaglasnoscu) && $odobrenePonudeSaSaglasnoscu->count() > 0)
                                    || (isset($odobrenePonudeSaPlana) && $odobrenePonudeSaPlana->count() > 0);
                            @endphp
                            @if(!$imaOdobreneListe)
                                <div class="alert alert-warning py-2 small mb-2">
                                    Nema ponuda sa dokumentom za ovaj projekat u listi.
                                    Dodajte dokument na ponudu (lista/analiza) ili označite odobrenu u <strong>Analizi ponuda</strong>.
                                    (ili <code>finalna</code> na listi ponuda).
                                </div>
                            @endif
                            <select id="bez_plana_odobrena_select" class="form-select" size="8" aria-label="Lista odobrenih ponuda">
                                <option value="">— Izaberite odobrenu ponudu —</option>
                                @if(isset($odobrenePonudeSaSaglasnoscu) && $odobrenePonudeSaSaglasnoscu->count())
                                    <optgroup label="Ponude sa dokumentom (analiza / lista)">
                                        @foreach($odobrenePonudeSaSaglasnoscu as $doc)
                                            @php
                                                $partner = trim((string) (
                                                    $doc->ponuda?->poslovniPartner?->naziv
                                                    ?? $doc->poslovniPartner?->naziv
                                                    ?? $doc->ponuda?->naziv_ponudjaca
                                                    ?? $doc->ponuda?->poslovni_partner_name
                                                    ?? $doc->poslovni_partner_name
                                                    ?? ''
                                                ));
                                                $vredRaw = $doc->ponuda?->vrednost_radova;
                                                $vred = ($vredRaw !== null && $vredRaw !== '') ? (float) $vredRaw : '';
                                                $valuta = $doc->ponuda?->valuta_placanja ?? '';
                                                $partnerId = $doc->ponuda?->poslovni_partner_id
                                                    ?? $doc->poslovni_partner_id
                                                    ?? '';
                                                $imaSaglasnost = !empty($doc->saglasnost_google_file_id);
                                                $grupe = $doc->ponuda?->grupeRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                if (empty($grupe) && $doc->ponuda?->grupaRadova) {
                                                    $grupe = [$doc->ponuda->grupaRadova->naziv];
                                                }
                                                $vrste = $doc->ponuda?->vrstaRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                $poz = $doc->ponuda?->pozicijaRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                $kat = implode(' | ', array_filter([
                                                    !empty($grupe) ? ('Grupa: ' . implode(', ', $grupe)) : null,
                                                    !empty($vrste) ? ('Vrsta: ' . implode(', ', $vrste)) : null,
                                                    !empty($poz) ? ('Pozicija: ' . implode(', ', $poz)) : null,
                                                ]));
                                                $searchBlob = strtolower(trim('pd ' . $doc->id . ' ' . $partner . ' ' . $kat));
                                            @endphp
                                            <option
                                                value="pd:{{ $doc->id }}"
                                                data-kind="pd"
                                                data-doc-id="{{ $doc->id }}"
                                                data-partner-id="{{ $partnerId }}"
                                                data-partner-name="{{ e($partner) }}"
                                                data-vrednost="{{ $vred !== '' ? number_format((float) $vred, 2, '.', '') : '' }}"
                                                data-valuta="{{ strtoupper(trim((string) $valuta)) }}"
                                                data-search="{{ e($searchBlob) }}"
                                            >
                                                PD #{{ $doc->id }} — {{ $partner !== '' ? $partner : 'Partner N/A' }}
                                                @if($vred !== '') — {{ number_format((float) $vred, 2, ',', '.') }} @endif
                                                @if($imaSaglasnost) — saglasnost @else — bez saglasnosti @endif
                                                @if($kat) — {{ \Illuminate\Support\Str::limit($kat, 80) }} @endif
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if(isset($odobrenePonudeSaPlana) && $odobrenePonudeSaPlana->count())
                                    <optgroup label="Plan podugovaranja (upload / Drive)">
                                        @foreach($odobrenePonudeSaPlana as $pf)
                                            @php
                                                $pl = $pf->plan;
                                                $partnerP = $pl?->poslovniPartner?->naziv ?? $pl?->kooperant ?? '';
                                                $partnerIdP = $pl?->poslovni_partner_id ?? '';
                                                $vredPRaw = $pf->value ?: ($pl?->vrednost_radova ?? '');
                                                $vredP = ($vredPRaw !== null && $vredPRaw !== '' && (float) $vredPRaw > 0)
                                                    ? number_format((float) $vredPRaw, 2, '.', '')
                                                    : '';
                                                $valutaP = $pf->currency ?: ($pl?->valuta ?? '');
                                                $katP = $pl
                                                    ? implode(' / ', array_filter([
                                                        $pl->grupaRadova ? trim(($pl->grupaRadova->sifra ?? '') . ' ' . ($pl->grupaRadova->naziv ?? '')) : null,
                                                        $pl->vrstaRadova ? trim(($pl->vrstaRadova->sifra ?? '') . ' ' . ($pl->vrstaRadova->naziv ?? '')) : null,
                                                        $pl->pozicijaRadova ? trim(($pl->pozicijaRadova->sifra ?? '') . ' ' . ($pl->pozicijaRadova->naziv ?? '')) : null,
                                                    ]))
                                                    : '';
                                                $fLabel = !empty($pf->google_file_id)
                                                    ? ('Drive — ' . ($pf->filename ?: 'fajl'))
                                                    : ('Lokalno — ' . ($pf->filename ? basename(str_replace('\\', '/', $pf->filename)) : 'fajl'));
                                                $searchBlobP = strtolower(trim('pf ' . $pf->id . ' plan ' . ($pl?->id ?? '') . ' ' . $partnerP . ' ' . $katP . ' ' . $fLabel));
                                            @endphp
                                            <option
                                                value="pf:{{ $pf->id }}"
                                                data-kind="pf"
                                                data-file-id="{{ $pf->id }}"
                                                data-plan-id="{{ $pl?->id ?? '' }}"
                                                data-partner-id="{{ $partnerIdP }}"
                                                data-partner-name="{{ e($partnerP) }}"
                                                data-vrednost="{{ $vredP }}"
                                                data-valuta="{{ strtoupper(trim((string) $valutaP)) }}"
                                                data-search="{{ e($searchBlobP) }}"
                                            >
                                                PF #{{ $pf->id }} | Plan #{{ $pl?->id ?? '?' }} | {{ $fLabel }}
                                                @if($partnerP) — {{ $partnerP }} @endif
                                                @if($vredP !== '') — {{ number_format((float) $vredP, 2, ',', '.') }} @endif
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            <small class="text-muted">„PD“ = odobrena ponuda iz analize. Ako ne izaberete stavku plana ispod, kreira se nova.</small>
                        </div>
                        <div id="sa_planom_block">
                        <div class="mb-2">
                            <label class="form-label">Stavka plana ugovaranja <span class="text-muted">(opciono)</span></label>
                            <input type="search" id="plan_search" class="form-control mb-2" placeholder="Pretraži stavke plana (šifra/kategorija/partner)..." autocomplete="off">

                            <div class="border rounded p-2" style="max-height: 220px; overflow-y: auto;">
                                <button type="button" class="btn btn-outline-dark w-100 text-start mb-2 plan-pick" data-plan-id="" id="plan_pick_none">
                                    <div class="fw-semibold">Bez stavke plana — kreira se nova</div>
                                    <div class="small text-muted">Podaci se preuzimaju sa odabrane odobrene ponude.</div>
                                </button>
                                @isset($planStavkeSaOdobrenom)
                                    @forelse($planStavkeSaOdobrenom as $ps)
                                        @php
                                            $gr = optional($ps->grupaRadova)->naziv ?? optional($ps->grupaRadova)->sifra ?? '';
                                            $vr = optional($ps->vrstaRadova)->naziv ?? optional($ps->vrstaRadova)->sifra ?? '';
                                            $po = optional($ps->pozicijaRadova)->naziv ?? optional($ps->pozicijaRadova)->sifra ?? '';
                                            $kategorije = array_filter([$gr, $vr, $po]);
                                            $listaOdobrena = $ps->odobrenaListaPonuda;
                                            $partnerName = (string) ($ps->kooperant
                                                ?? optional($listaOdobrena?->poslovniPartner)->naziv
                                                ?? $listaOdobrena?->naziv_ponudjaca
                                                ?? optional($ps->odobrenaPonuda?->ponuda?->poslovniPartner)->naziv
                                                ?? $ps->odobrenaPonuda?->ponuda?->naziv_ponudjaca
                                                ?? optional($ps->poslovniPartner)->naziv
                                                ?? '');
                                            $partnerId = $ps->poslovni_partner_id
                                                ?? $listaOdobrena?->poslovni_partner_id
                                                ?? $ps->odobrenaPonuda?->ponuda?->poslovni_partner_id;
                                            $sifra = (string) ($ps->sifra_ugovaranja ?? $ps->id);
                                            $searchBlob = strtolower(trim($sifra . ' ' . implode(' ', $kategorije) . ' ' . $partnerName));
                                        @endphp
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary w-100 text-start mb-2 plan-pick"
                                            data-plan-id="{{ $ps->id }}"
                                            data-search="{{ e($searchBlob) }}"
                                        >
                                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                                <div>
                                                    <div class="fw-semibold">{{ $sifra }}</div>
                                                    <div class="small text-muted">
                                                        {{ implode(' / ', $kategorije) ?: ('Plan #' . $ps->id) }}
                                                        @if($partnerName !== '') — {{ $partnerName }} @endif
                                                    </div>
                                                </div>
                                                <div class="small text-muted">
                                                    @if($ps->pocetak_ir) {{ \Carbon\Carbon::parse($ps->pocetak_ir)->format('d.m.Y') }} @endif
                                                    @if($ps->kraj_ir) — {{ \Carbon\Carbon::parse($ps->kraj_ir)->format('d.m.Y') }} @endif
                                                </div>
                                            </div>
                                        </button>
                                    @empty
                                        <div class="text-muted small">Nema postojećih stavki plana sa odobrenom ponudom.</div>
                                    @endforelse
                                @endisset
                            </div>

                            {{-- Hidden select stays as the canonical form field + data carrier for autofill --}}
                            <select name="plan_id" id="plan_id" class="form-select d-none">
                                <option value="">— Bez stavke plana (kreira se nova) —</option>
                                @isset($planStavkeSaOdobrenom)
                                    @foreach($planStavkeSaOdobrenom as $ps)
                                        @php
                                            $gr = optional($ps->grupaRadova)->naziv ?? optional($ps->grupaRadova)->sifra ?? '';
                                            $vr = optional($ps->vrstaRadova)->naziv ?? optional($ps->vrstaRadova)->sifra ?? '';
                                            $po = optional($ps->pozicijaRadova)->naziv ?? optional($ps->pozicijaRadova)->sifra ?? '';
                                            $kategorije = array_filter([$gr, $vr, $po]);
                                            $listaOdobrena = $ps->odobrenaListaPonuda;
                                            $partnerName = (string) ($ps->kooperant
                                                ?? optional($listaOdobrena?->poslovniPartner)->naziv
                                                ?? $listaOdobrena?->naziv_ponudjaca
                                                ?? optional($ps->odobrenaPonuda?->ponuda?->poslovniPartner)->naziv
                                                ?? $ps->odobrenaPonuda?->ponuda?->naziv_ponudjaca
                                                ?? optional($ps->poslovniPartner)->naziv
                                                ?? '');
                                            $partnerId = $ps->poslovni_partner_id
                                                ?? $listaOdobrena?->poslovni_partner_id
                                                ?? $ps->odobrenaPonuda?->ponuda?->poslovni_partner_id;
                                        @endphp
                                        <option
                                            value="{{ $ps->id }}"
                                            data-valuta="{{ $ps->valuta ?? '' }}"
                                            data-vrednost="{{ $ps->vrednost_radova ?? '' }}"
                                            data-pocetak="{{ $ps->pocetak_ir ? \Carbon\Carbon::parse($ps->pocetak_ir)->format('Y-m-d') : '' }}"
                                            data-kraj="{{ $ps->kraj_ir ? \Carbon\Carbon::parse($ps->kraj_ir)->format('Y-m-d') : '' }}"
                                            data-uslovi="{{ e((string) ($ps->dinamika_placanja ?? '')) }}"
                                            data-napomene="{{ e((string) ($ps->napomene ?? '')) }}"
                                            data-partner-id="{{ $partnerId ?? '' }}"
                                            data-partner-name="{{ e($partnerName) }}"
                                        >
                                            {{ $ps->sifra_ugovaranja ?? $ps->id }} — {{ implode(' / ', $kategorije) ?: 'Plan #' . $ps->id }}@if($partnerName !== '') — {{ $partnerName }}@endif
                                        </option>
                                    @endforeach
                                @endisset
                            </select>
                            <small class="text-muted">Opciono. Ako nije izabrana, pri čuvanju se kreira nova stavka plana iz odobrene ponude.</small>
                        </div>
                        <div class="mb-2 d-none" id="odobrena_ponuda_block" aria-hidden="true">
                            <select name="odobrena_ponuda_file_id" id="odobrena_ponuda_file_id" class="form-select">
                                <option value="">— Izaberite odobrenu ponudu —</option>
                                @isset($odobrenaPonudaFiles)
                                    @foreach($odobrenaPonudaFiles as $of)
                                        @php
                                            $ofPartnerId = optional($of->plan)->poslovni_partner_id;
                                            $ofPartnerName = optional(optional($of->plan)->poslovniPartner)->naziv ?? optional($of->plan)->kooperant;
                                            $odobrenaZauzeta = in_array($of->id, $zauzeteOdobrenaIds ?? [], true);
                                        @endphp
                                        <option
                                            value="{{ $of->id }}"
                                            data-plan-id="{{ $of->plan_ugovaranja_id }}"
                                            data-partner-id="{{ $ofPartnerId ?? '' }}"
                                            data-partner-name="{{ e((string) ($ofPartnerName ?? '')) }}"
                                            data-taken="{{ $odobrenaZauzeta ? '1' : '0' }}"
                                        >
                                            {{ optional($of->plan)->sifra_ugovaranja ?? 'Plan #'.$of->plan_ugovaranja_id }} — {{ $of->filename ? basename($of->filename) : 'Dokument #'.$of->id }}@if($odobrenaZauzeta) (već ima ugovor)@endif
                                        </option>
                                    @endforeach
                                @endisset
                            </select>
                            <div id="odobrena_auto_label" class="d-none"></div>
                            <small id="odobrena_ponuda_hint" class="d-none"></small>
                        </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Poslovni partner / Kooperant</label>
                            <input type="hidden" name="supplier_id" id="supplier_id" value="" />
                            <input type="text" id="kooperant_search" class="form-control" placeholder="Popunjava se iz odobrene ponude..." autocomplete="off" />
                            <div id="kooperant_dropdown" class="list-group position-absolute w-100 shadow-sm" style="z-index: 1050; max-height: 220px; overflow-y: auto; display: none;"></div>
                            <small class="text-muted">Automatski iz odabrane odobrene ponude; može se i ručno pretražiti.</small>
                        </div>

                        <hr class="my-3">
                        <h6 class="mb-2">Podaci ugovora podizvođača</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label">Vrednost radova / ugovora</label>
                                <input type="text" inputmode="decimal" name="vrednost" id="ugovor_vrednost" class="form-control" placeholder="npr. 142.138,02">
                                <small class="text-muted">Automatski iz odobrene ponude. Format: 1.234.567,89</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Valuta</label>
                                <select name="valuta" id="ugovor_valuta" class="form-select">
                                    <option value="">(preuzmi sa plana)</option>
                                    <option value="EUR">EUR</option>
                                    <option value="RSD">RSD</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Početak (plan)</label>
                                <input type="date" name="pocetak" id="ugovor_pocetak" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Kraj (plan)</label>
                                <input type="date" name="kraj" id="ugovor_kraj" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Uslovi plaćanja / dinamika plaćanja</label>
                                <textarea name="uslovi_placanja" id="ugovor_uslovi" class="form-control" rows="2" placeholder="(preuzmi sa plana)"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Napomene</label>
                                <textarea name="napomene" id="ugovor_napomene" class="form-control" rows="2" placeholder="(preuzmi sa plana)"></textarea>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="ugovor_avans" name="avans">
                                    <label class="form-check-label" for="ugovor_avans">Avans</label>
                                </div>
                                <div class="row g-2 mt-1">
                                    <div class="col-6">
                                        <label class="form-label small mb-0" for="ugovor_avans_tip">Tip</label>
                                        <select name="avans_tip" id="ugovor_avans_tip" class="form-select form-select-sm">
                                            <option value="procenat" selected>Procenat (%)</option>
                                            <option value="iznos">Fiksni iznos</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small mb-0" for="ugovor_avans_iznos" id="ugovor_avans_iznos_label">Vrednost (%)</label>
                                        <input type="number" step="0.01" min="0" name="avans_iznos" id="ugovor_avans_iznos" class="form-control form-control-sm" placeholder="npr. 20">
                                    </div>
                                </div>
                                <div id="ugovor_avans_preview" class="form-text"></div>
                                <label class="form-label small mb-0 mt-2" for="ugovor_avans_osnova_datuma">Rok plaćanja avansa od</label>
                                <select name="avans_osnova_datuma" id="ugovor_avans_osnova_datuma" class="form-select form-select-sm">
                                    <option value="potpisivanje_ugovora" selected>Datuma zaključenja ugovora</option>
                                    <option value="uvodjenje_u_posao">Uvođenja u posao</option>
                                </select>
                                <div id="ugovor_datum_potpisivanja_wrap" class="mt-1">
                                    <label class="form-label small mb-0" for="ugovor_datum_potpisivanja">Datum zaključenja ugovora</label>
                                    <input type="date" name="datum_potpisivanja" id="ugovor_datum_potpisivanja" class="form-control form-control-sm">
                                    <div class="form-text">Za plan avansa: ovaj datum + broj dana plaćanja partnera.</div>
                                </div>
                                <div class="form-text">Valuta avansa = valuta ugovora.</div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="ugovor_bznr" name="bznr">
                                    <label class="form-check-label" for="ugovor_bznr">BZnR</label>
                                </div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" value="1" id="ugovor_otpad" name="otpad">
                                    <label class="form-check-label" for="ugovor_otpad">Otpad</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="small text-muted mb-1">Garancija</div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1">Instrument</label>
                                        <div class="d-flex flex-wrap gap-3">
                                            <div class="form-check m-0">
                                                <input class="form-check-input" type="radio" value="bankarska_garancija" id="ugovor_bankarska" name="garancija_instrument">
                                                <label class="form-check-label" for="ugovor_bankarska">Bankarska garancija</label>
                                            </div>
                                            <div class="form-check m-0">
                                                <input class="form-check-input" type="radio" value="menica" id="ugovor_menica" name="garancija_instrument">
                                                <label class="form-check-label" for="ugovor_menica">Menica</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1" for="ugovor_garancija_tip">Koja garancija</label>
                                        <select class="form-select" id="ugovor_garancija_tip" name="garancija_tip">
                                            <option value="">— bez garancije —</option>
                                            <option value="dobro_izvrsenje_posla">Dobro izvršenje posla</option>
                                            <option value="garancija_garantni_rok">Garantni rok</option>
                                            <option value="depozit">Depozit</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1" for="ugovor_garancija_procenat">Procenat garancije</label>
                                        <input type="number" step="0.01" min="0" max="100" name="garancija_procenat" id="ugovor_garancija_procenat" class="form-control" placeholder="npr. 10">
                                    </div>
                                </div>
                                <div id="ugovor_zadrzavanje_preview" class="form-text mt-1"></div>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Datoteka</label>
                            <input type="file" name="file" class="form-control" required />
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" id="uploadBtn" class="btn btn-primary">Sačuvaj ugovor</button>
                            <span id="uploadMsg" class="ms-2 align-self-center small fw-semibold text-danger" role="status" aria-live="polite"></span>
                        </div>
                    </form>
                    @php $podugUploadUrl = route('plan.podugovaranja.upload', $project->id); @endphp
                    <script>
                    (function () {
                        var uploadUrl = @json($podugUploadUrl);
                        window.__planPodugUploadUrl = uploadUrl;
                        function bindUploadUgovor() {
                            var btn = document.getElementById('uploadBtn');
                            var form = document.getElementById('uploadForm');
                            var msg = document.getElementById('uploadMsg');
                            if (!btn || !form || btn.dataset.uploadBound === '1') return;
                            btn.dataset.uploadBound = '1';
                            function resolveOdobrenaSelection() {
                                var hidPd = document.getElementById('ponuda_dokument_id');
                                var hidPf = document.getElementById('plan_odobrena_file_id');
                                var bezSel = document.getElementById('bez_plana_odobrena_select');
                                if (hidPd) hidPd.value = '';
                                if (hidPf) hidPf.value = '';
                                if (bezSel && bezSel.value) {
                                    var opt = bezSel.options[bezSel.selectedIndex];
                                    if (opt && opt.getAttribute('data-kind') === 'pd' && hidPd) {
                                        hidPd.value = opt.getAttribute('data-doc-id') || '';
                                    } else if (opt && opt.getAttribute('data-kind') === 'pf' && hidPf) {
                                        hidPf.value = opt.getAttribute('data-file-id') || '';
                                    }
                                }
                                if ((hidPd && hidPd.value) || (hidPf && hidPf.value)) return true;
                                var planId = (document.getElementById('plan_id') || {}).value || '';
                                var sel = document.getElementById('odobrena_ponuda_file_id');
                                if (!sel || !planId) return false;
                                if (sel.value) return true;
                                var autoMap = window.__autoOdobrenaByPlanId || {};
                                var autoId = autoMap[planId] || autoMap[String(planId)];
                                if (autoId) {
                                    sel.value = String(autoId);
                                    return true;
                                }
                                if (typeof filterOdobrenaOptions === 'function') {
                                    try { filterOdobrenaOptions(); } catch (e) {}
                                }
                                return !!(sel.value);
                            }

                            btn.addEventListener('click', function () {
                                var hasOdobrena = resolveOdobrenaSelection();
                                var fileEl = form.querySelector('input[type="file"][name="file"]');
                                var hasFile = fileEl && fileEl.files && fileEl.files.length > 0;
                                var missing = [];
                                if (!hasOdobrena) missing.push('odobrenu ponudu');
                                if (!hasFile) missing.push('datoteku ugovora');
                                if (missing.length) {
                                    var txt = 'Popunite: ' + missing.join(', ') + '.';
                                    if (msg) { msg.textContent = txt; }
                                    alert(txt);
                                    return;
                                }
                                var fd = new FormData(form);
                                ['avans','bznr','otpad'].forEach(function (n) {
                                    var el = form.querySelector('input[name="' + n + '"]');
                                    fd.set(n, el && el.checked ? '1' : '0');
                                });
                                fd.append('_ajax', '1');
                                btn.textContent = 'Šaljem...';
                                if (msg) msg.textContent = 'Čuvanje u toku...';
                                fetch(uploadUrl, {
                                    method: 'POST',
                                    body: fd,
                                    credentials: 'same-origin',
                                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                                }).then(function (res) {
                                    var ct = (res.headers.get('content-type') || '').toLowerCase();
                                    if (!ct.includes('application/json')) {
                                        if (res.status === 419) throw new Error('Sesija istekla — osvežite stranicu (F5).');
                                        throw new Error('Greška ' + res.status);
                                    }
                                    return res.json().then(function (j) { return { res: res, j: j }; });
                                }).then(function (o) {
                                    if (!o.res.ok || !(o.j && o.j.success)) {
                                        var err = (o.j && (o.j.error || o.j.message)) || '';
                                        if (!err && o.j && o.j.errors) err = Object.values(o.j.errors).flat().join(' ');
                                        throw new Error(err || ('Greška ' + o.res.status));
                                    }
                                    if (msg) msg.textContent = 'Sačuvano. Osvežavanje...';
                                    setTimeout(function () { location.reload(); }, 500);
                                }).catch(function (e) {
                                    console.error(e);
                                    var t = 'Greška: ' + (e && e.message ? e.message : 'nepoznata');
                                    if (msg) msg.textContent = t;
                                    alert(t);
                                }).finally(function () {
                                    btn.textContent = 'Sačuvaj ugovor';
                                });
                            });
                        }
                        if (document.readyState === 'loading') {
                            document.addEventListener('DOMContentLoaded', bindUploadUgovor);
                        } else {
                            bindUploadUgovor();
                        }
                    })();
                    </script>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card mb-3 contract-list-card">
                <div class="card-body">
                    <div class="contract-panel-title d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0"><i class="bi bi-archive me-2"></i>Postojeći ugovori i aneksi</h5>
                        <span class="badge rounded-pill bg-secondary">{{ $documents->count() }}</span>
                    </div>

                    @if($documents->count())
                        <div class="row g-3">
                            @foreach($documents as $d)
                                @php
                                    $planFile = null;
                                    if ($d->plan_ugovaranja_id) {
                                        // Najpre pokušaj pronaći fajl ugovora kreiran u trenutku upisa ovog ugovora
                                        // (najnoviji ugovor-fajl sa created_at <= ugovor.created_at), pa fallback na poslednji.
                                        $planFile = \App\Models\PlanUgovaranjaFile::where('plan_ugovaranja_id', $d->plan_ugovaranja_id)
                                            ->where('type', 'ugovor')
                                            ->when($d->created_at, function ($q) use ($d) {
                                                $q->where('created_at', '<=', $d->created_at);
                                            })
                                            ->orderBy('created_at', 'desc')
                                            ->first();
                                        if (!$planFile) {
                                            $planFile = \App\Models\PlanUgovaranjaFile::where('plan_ugovaranja_id', $d->plan_ugovaranja_id)
                                                ->where('type', 'ugovor')
                                                ->orderBy('created_at', 'desc')
                                                ->first();
                                        }
                                    }
                                    $ugovorUrl = null;
                                    if (!empty($d->google_file_id)) {
                                        $ugovorUrl = 'https://drive.google.com/file/d/' . $d->google_file_id . '/view';
                                    } elseif ($planFile && !empty($planFile->filename)) {
                                        try { $ugovorUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($planFile->filename); } catch (\Throwable $e) { $ugovorUrl = null; }
                                    }
                                    $odobrenaPonudaUrl = null;
                                    if ($d->odobrenaPonudaFile && !empty($d->odobrenaPonudaFile->filename)) {
                                        try { $odobrenaPonudaUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($d->odobrenaPonudaFile->filename); } catch (\Throwable $e) { $odobrenaPonudaUrl = null; }
                                    }
                                @endphp
                                <div class="col-12">
                                    <div class="card shadow-sm contract-document-card">
                                        <div class="card-header bg-light">
                                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                                                <div>
                                                    <div class="small text-uppercase fw-semibold text-muted mb-1">Ugovor podizvođača</div>
                                                    <h6 class="mb-1">{{ optional($d->partner)->naziv ?? 'Kooperant #' . ($d->poslovni_partner_id ?? '-') }}</h6>
                                                    <small class="text-muted"><i class="bi bi-calendar3 me-1"></i>{{ $d->created_at?->format('d.m.Y H:i') ?? '-' }}</small>
                                                </div>
                                                @if($d->vrednost !== null && $d->vrednost !== '')
                                                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle fs-6">
                                                        {{ number_format((float) $d->vrednost, 2, ',', '.') }} {{ $d->valuta }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="ugovor-actions d-flex align-items-center flex-wrap gap-2">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary pick-aneks ugovor-action-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#anexModal"
                                                        data-plan-id="{{ $d->plan_ugovaranja_id }}"
                                                        data-ugovor-id="{{ $d->id }}"
                                                        data-partner-name="{{ e(optional($d->partner)->naziv ?? '') }}">
                                                    <i class="bi bi-file-earmark-plus"></i> Dodaj aneks
                                                </button>
                                                @if($ugovorUrl)
                                                    <a href="{{ $ugovorUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary ugovor-action-btn">
                                                        <i class="bi bi-file-earmark-text"></i> Pogledaj ugovor
                                                    </a>
                                                @else
                                                    <button type="button" class="btn btn-sm btn-outline-secondary ugovor-action-btn" disabled title="Fajl ugovora nije priložen">
                                                        <i class="bi bi-file-earmark-x"></i> Ugovor: bez fajla
                                                    </button>
                                                @endif
                                                <button type="button"
                                                        id="edit-ugovor-{{ $d->id }}"
                                                        class="btn btn-sm btn-outline-warning edit-ugovor ugovor-action-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editUgovorModal"
                                                        data-ugovor-id="{{ $d->id }}"
                                                        data-plan-id="{{ $d->plan_ugovaranja_id }}"
                                                        data-odobrena-ponuda-file-id="{{ $d->odobrena_ponuda_file_id }}"
                                                        data-partner-id="{{ $d->poslovni_partner_id ?? '' }}"
                                                        data-partner-name="{{ e(optional($d->partner)->naziv ?? '') }}"
                                                        data-ugovor-url="{{ e($ugovorUrl ?? '') }}"
                                                        data-vrednost="{{ $d->vrednost !== null && $d->vrednost !== '' ? number_format((float) $d->vrednost, 2, ',', '.') : '' }}"
                                                        data-valuta="{{ $d->valuta ?? '' }}"
                                                        data-pocetak="{{ optional($d->pocetak)->format('Y-m-d') ?? ($d->planUgovaranja?->pocetak_ir ? \Carbon\Carbon::parse($d->planUgovaranja->pocetak_ir)->format('Y-m-d') : '') }}"
                                                        data-kraj="{{ optional($d->kraj)->format('Y-m-d') ?? ($d->planUgovaranja?->kraj_ir ? \Carbon\Carbon::parse($d->planUgovaranja->kraj_ir)->format('Y-m-d') : '') }}"
                                                        data-uslovi-placanja="{{ e($d->uslovi_placanja ?? '') }}"
                                                        data-napomene="{{ e($d->napomene ?? '') }}"
                                                        data-avans="{{ ($d->avans || (float) ($d->avans_iznos ?? 0) > 0) ? 1 : 0 }}"
                                                        data-avans-iznos="{{ $d->avans_iznos !== null && $d->avans_iznos !== '' ? rtrim(rtrim(number_format((float) $d->avans_iznos, 2, '.', ''), '0'), '.') : '' }}"
                                                        data-avans-tip="{{ $d->avansTip() }}"
                                                        data-avans-osnova-datuma="{{ $d->avansOsnovaDatuma() }}"
                                                        data-datum-potpisivanja="{{ optional($d->datum_potpisivanja)->format('Y-m-d') ?? '' }}"
                                                        data-bznr="{{ $d->bznr ? 1 : 0 }}"
                                                        data-otpad="{{ $d->otpad ? 1 : 0 }}"
                                                        data-bankarska-garancija="{{ $d->bankarska_garancija ? 1 : 0 }}"
                                                        data-menica="{{ $d->menica ? 1 : 0 }}"
                                                        data-dobro-izvrsenje-posla="{{ $d->dobro_izvrsenje_posla ? 1 : 0 }}"
                                                        data-garancija-garantni-rok="{{ $d->garancija_garantni_rok ? 1 : 0 }}"
                                                        data-depozit="{{ $d->depozit ? 1 : 0 }}"
                                                        data-garancija-procenat="{{ $d->garancija_procenat !== null && $d->garancija_procenat !== '' ? rtrim(rtrim(number_format((float) $d->garancija_procenat, 2, '.', ''), '0'), '.') : '' }}"
                                                        title="Izmeni podatke ugovora">
                                                    <i class="bi bi-pencil-square"></i> Izmeni ugovor
                                                </button>
                                                @if($d->canBeDeletedBy(auth()->user()))
                                                <form method="POST"
                                                      action="{{ route('plan.podugovaranja.ugovor.delete', [$project->id, $d->id]) }}"
                                                      class="ugovor-action-form m-0"
                                                      onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovaj ugovor podizvođača?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger ugovor-action-btn" title="Obriši ugovor">
                                                        <i class="bi bi-trash"></i> Obriši
                                                    </button>
                                                </form>
                                                @endif
                                                @if($odobrenaPonudaUrl)
                                                    <a href="{{ $odobrenaPonudaUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-info ugovor-action-btn">
                                                        <i class="bi bi-clipboard-check"></i> Odobrena ponuda
                                                    </a>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="card-body">
                                            @if(($d->aneksi?->count() ?? 0) > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-hover mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th style="width: 140px;">Datum</th>
                                                                <th>Dokument</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($d->aneksi as $ax)
                                                                <tr>
                                                                    <td>{{ $ax->created_at?->format('d.m.Y') ?? '-' }}</td>
                                                                    <td>
                                                                        @if(!empty($ax->path))
                                                                            <a href="{{ Storage::disk($ax->storage_disk)->url($ax->path) }}" target="_blank">
                                                                                {{ $ax->original_name ?? 'Aneks' }}
                                                                            </a>
                                                                        @else
                                                                            <span class="text-muted">-</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @else
                                                <div class="text-muted small">Nema aneksa.</div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-file-earmark-x fs-2 d-block mb-2"></i>
                            <div class="fw-semibold">Nema unetih ugovora</div>
                            <div class="small">Izaberite odobrenu ponudu i unesite prvi ugovor u formi sa leve strane.</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Aneks modal (separate form) --}}
    <div class="modal fade" id="anexModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">Dodaj aneks</h5>
                        <div class="small text-muted" id="anexModalSubtitle">—</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('plan.podugovaranja.upload', [$project->id]) }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="type" value="anex">
                    <input type="hidden" name="ugovor_podizvodjac_id" id="anex_ugovor_id" value="">
                    <input type="hidden" name="plan_id" id="anex_plan_id" value="">
                    <div class="modal-body">
                        <div class="mb-2">
                            <label class="form-label">Aneks dokument <span class="text-danger">*</span></label>
                            <input type="file" name="file" class="form-control" required>
                            <div class="form-text">Aneks se vezuje na izabrani ugovor (sa desne strane).</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-primary">Sačuvaj aneks</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal za izmenu postojećeg ugovora podizvođača --}}
    <div class="modal fade" id="editUgovorModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form id="editUgovorForm" method="POST" action="" enctype="multipart/form-data" class="modal-content">
                @csrf
                <input type="hidden" name="_ajax" value="1">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">Izmena ugovora podizvođača</h5>
                        <div class="small text-muted" id="editUgovorSubtitle">—</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                        <div id="editUgovorMsg" class="small mb-2"></div>
                        <div class="mb-2">
                            <label class="form-label">Stavka plana ugovaranja <span class="text-danger">*</span></label>
                            <select name="plan_id" id="edit_plan_id" class="form-select">
                                <option value="">— Izaberite stavku plana —</option>
                                @php
                                    $editPlanOptions = collect($planStavkeSaOdobrenom ?? []);
                                    // Uključi i planove koji već imaju ugovor (npr. van dinamike), čak i ako nisu u „sa odobrenom“ listi.
                                    $editPlanIds = $editPlanOptions->pluck('id')->map(fn ($id) => (int) $id)->all();
                                    foreach (($documents ?? collect()) as $docUgovor) {
                                        $planDoc = $docUgovor->planUgovaranja;
                                        if ($planDoc && ! in_array((int) $planDoc->id, $editPlanIds, true)) {
                                            $editPlanOptions->push($planDoc);
                                            $editPlanIds[] = (int) $planDoc->id;
                                        }
                                    }
                                    $editPlanOptions = $editPlanOptions->sortBy(fn ($ps) => (string) ($ps->sifra_ugovaranja ?? $ps->id))->values();
                                @endphp
                                @foreach($editPlanOptions as $ps)
                                        @php
                                            $gr = optional($ps->grupaRadova)->naziv ?? optional($ps->grupaRadova)->sifra ?? '';
                                            $vr = optional($ps->vrstaRadova)->naziv ?? optional($ps->vrstaRadova)->sifra ?? '';
                                            $po = optional($ps->pozicijaRadova)->naziv ?? optional($ps->pozicijaRadova)->sifra ?? '';
                                            $kategorije = array_filter([$gr, $vr, $po]);
                                            $listaOdobrena = $ps->odobrenaListaPonuda;
                                            $partnerName = (string) ($ps->kooperant
                                                ?? optional($listaOdobrena?->poslovniPartner)->naziv
                                                ?? $listaOdobrena?->naziv_ponudjaca
                                                ?? optional($ps->odobrenaPonuda?->ponuda?->poslovniPartner)->naziv
                                                ?? $ps->odobrenaPonuda?->ponuda?->naziv_ponudjaca
                                                ?? optional($ps->poslovniPartner)->naziv
                                                ?? '');
                                            $partnerId = $ps->poslovni_partner_id
                                                ?? $listaOdobrena?->poslovni_partner_id
                                                ?? $ps->odobrenaPonuda?->ponuda?->poslovni_partner_id;
                                        @endphp
                                        <option
                                            value="{{ $ps->id }}"
                                            data-valuta="{{ $ps->valuta ?? '' }}"
                                            data-vrednost="{{ $ps->vrednost_radova ?? '' }}"
                                            data-pocetak="{{ $ps->pocetak_ir ? \Carbon\Carbon::parse($ps->pocetak_ir)->format('Y-m-d') : '' }}"
                                            data-kraj="{{ $ps->kraj_ir ? \Carbon\Carbon::parse($ps->kraj_ir)->format('Y-m-d') : '' }}"
                                            data-uslovi="{{ e((string) ($ps->dinamika_placanja ?? '')) }}"
                                            data-napomene="{{ e((string) ($ps->napomene ?? '')) }}"
                                            data-partner-id="{{ $partnerId ?? '' }}"
                                            data-partner-name="{{ e($partnerName) }}"
                                        >
                                            {{ $ps->sifra_ugovaranja ?? $ps->id }} — {{ implode(' / ', $kategorije) ?: 'Plan #' . $ps->id }}@if($partnerName !== '') — {{ $partnerName }}@endif
                                        </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Odobrena ponuda (1:1 sa ugovorom) <span class="text-danger">*</span></label>
                            <select name="odobrena_ponuda_file_id" id="edit_odobrena_ponuda_file_id" class="form-select">
                                <option value="">— Izaberite odobrenu ponudu —</option>
                                @isset($odobrenaPonudaFiles)
                                    @foreach($odobrenaPonudaFiles as $of)
                                        @php
                                            $ofPartnerId = optional($of->plan)->poslovni_partner_id;
                                            $ofPartnerName = optional(optional($of->plan)->poslovniPartner)->naziv ?? optional($of->plan)->kooperant;
                                        @endphp
                                        <option
                                            value="{{ $of->id }}"
                                            data-plan-id="{{ $of->plan_ugovaranja_id }}"
                                            data-partner-id="{{ $ofPartnerId ?? '' }}"
                                            data-partner-name="{{ e((string) ($ofPartnerName ?? '')) }}"
                                        >
                                            {{ optional($of->plan)->sifra_ugovaranja ?? 'Plan #'.$of->plan_ugovaranja_id }} — {{ $of->filename ? basename($of->filename) : 'Dokument #'.$of->id }}
                                        </option>
                                    @endforeach
                                @endisset
                            </select>
                            <div class="form-text">Ako je bila zakačena pogrešna odobrena ponuda, ovde može da se ispravi.</div>
                        </div>
                        <div class="mb-2 position-relative">
                            <label class="form-label">Kooperant / Dobavljač (opciono)</label>
                            <input type="hidden" name="supplier_id" id="edit_supplier_id" value="" />
                            <input type="text" id="edit_kooperant_search" class="form-control" placeholder="Pretraži po nazivu..." autocomplete="off" />
                            <div id="edit_kooperant_dropdown" class="list-group position-absolute w-100 shadow-sm" style="z-index: 1060; max-height: 220px; overflow-y: auto; display: none;"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Datoteka ugovora</label>
                            <div id="editCurrentUgovorFile" class="small text-muted mb-1">Trenutni dokument: —</div>
                            <input type="file" name="file" id="edit_file" class="form-control">
                            <div class="form-text">Ako izabereš novi fajl, zameniće se postojeći/pogrešno priložen ugovor.</div>
                        </div>
                        <hr class="my-3">
                        <h6 class="mb-2">Podaci ugovora podizvođača</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label">Vrednost ugovora</label>
                                <input type="text" inputmode="decimal" name="vrednost" id="edit_vrednost" class="form-control" placeholder="npr. 142.138,02">
                                <div class="form-text">Format: 1.234.567,89</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Valuta</label>
                                <select name="valuta" id="edit_valuta" class="form-select">
                                    <option value="">(nepoznato)</option>
                                    <option value="EUR">EUR</option>
                                    <option value="RSD">RSD</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Početak (plan)</label>
                                <input type="date" name="pocetak" id="edit_pocetak" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Kraj (plan)</label>
                                <input type="date" name="kraj" id="edit_kraj" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Uslovi plaćanja / dinamika plaćanja</label>
                                <textarea name="uslovi_placanja" id="edit_uslovi" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Napomene</label>
                                <textarea name="napomene" id="edit_napomene" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="edit_avans" name="avans">
                                    <label class="form-check-label" for="edit_avans">Avans</label>
                                </div>
                                <div class="row g-2 mt-1">
                                    <div class="col-6">
                                        <label class="form-label small mb-0" for="edit_avans_tip">Tip</label>
                                        <select name="avans_tip" id="edit_avans_tip" class="form-select form-select-sm">
                                            <option value="procenat">Procenat (%)</option>
                                            <option value="iznos">Fiksni iznos</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small mb-0" for="edit_avans_iznos" id="edit_avans_iznos_label">Vrednost (%)</label>
                                        <input type="number" step="0.01" min="0" name="avans_iznos" id="edit_avans_iznos" class="form-control form-control-sm" placeholder="npr. 20">
                                    </div>
                                </div>
                                <div id="edit_avans_preview" class="form-text"></div>
                                <label class="form-label small mb-0 mt-2" for="edit_avans_osnova_datuma">Rok plaćanja avansa od</label>
                                <select name="avans_osnova_datuma" id="edit_avans_osnova_datuma" class="form-select form-select-sm">
                                    <option value="potpisivanje_ugovora">Datuma zaključenja ugovora</option>
                                    <option value="uvodjenje_u_posao">Uvođenja u posao</option>
                                </select>
                                <div id="edit_datum_potpisivanja_wrap" class="mt-1">
                                    <label class="form-label small mb-0" for="edit_datum_potpisivanja">Datum zaključenja ugovora</label>
                                    <input type="date" name="datum_potpisivanja" id="edit_datum_potpisivanja" class="form-control form-control-sm">
                                    <div class="form-text">Za plan avansa: ovaj datum + broj dana plaćanja partnera.</div>
                                </div>
                                <div class="form-text">Valuta avansa = valuta ugovora.</div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="edit_bznr" name="bznr">
                                    <label class="form-check-label" for="edit_bznr">BZnR</label>
                                </div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" value="1" id="edit_otpad" name="otpad">
                                    <label class="form-check-label" for="edit_otpad">Otpad</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="small text-muted mb-1">Garancija</div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1">Instrument</label>
                                        <div class="d-flex flex-wrap gap-3">
                                            <div class="form-check m-0">
                                                <input class="form-check-input" type="radio" value="bankarska_garancija" id="edit_bankarska" name="garancija_instrument">
                                                <label class="form-check-label" for="edit_bankarska">Bankarska garancija</label>
                                            </div>
                                            <div class="form-check m-0">
                                                <input class="form-check-input" type="radio" value="menica" id="edit_menica" name="garancija_instrument">
                                                <label class="form-check-label" for="edit_menica">Menica</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1" for="edit_garancija_tip">Koja garancija</label>
                                        <select class="form-select" id="edit_garancija_tip" name="garancija_tip">
                                            <option value="">— bez garancije —</option>
                                            <option value="dobro_izvrsenje_posla">Dobro izvršenje posla</option>
                                            <option value="garancija_garantni_rok">Garantni rok</option>
                                            <option value="depozit">Depozit</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1" for="edit_garancija_procenat">Procenat garancije</label>
                                        <input type="number" step="0.01" min="0" max="100" name="garancija_procenat" id="edit_garancija_procenat" class="form-control" placeholder="npr. 10">
                                    </div>
                                </div>
                                <div id="edit_zadrzavanje_preview" class="form-text mt-1"></div>
                            </div>
                        </div>
                        <div class="form-text mt-2">Promene se čuvaju na postojećem ugovoru; ako je izabrana nova datoteka, ona postaje link za „Pogledaj ugovor”.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary" id="editUgovorSaveBtn">Sačuvaj izmene</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.__eligibleOdobrenaByPlan = @json($eligibleOdobrenaIdsByPlan ?? []);
window.__autoOdobrenaByPlanId = @json($autoOdobrenaByPlanId ?? []);

function initAzuUgovaranjaPage(){
    function parseSrAmount(value) {
        if (value === null || value === undefined) return 0;
        let s = String(value).trim().replace(/\u00a0/g, '').replace(/\s/g, '');
        if (s === '') return 0;
        if (s.indexOf(',') >= 0) {
            s = s.replace(/\./g, '').replace(',', '.');
        }
        const n = parseFloat(s);
        return Number.isFinite(n) ? n : 0;
    }

    function formatSrAmount(amount) {
        const n = Number(amount);
        if (!Number.isFinite(n)) return '';
        try {
            return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
        } catch (e) {
            const parts = n.toFixed(2).split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return parts.join(',');
        }
    }

    function formatDerivedAmount(amount, valuta) {
        const n = Number(amount);
        if (!Number.isFinite(n) || n <= 0) return '';
        return formatSrAmount(n) + ' ' + (valuta || '');
    }

    function bindUgovorDerivedPreview(cfg) {
        const vrednostEl = document.getElementById(cfg.vrednostId);
        const valutaEl = document.getElementById(cfg.valutaId);
        const avansChk = document.getElementById(cfg.avansChkId);
        const avansPct = document.getElementById(cfg.avansPctId);
        const avansTipEl = document.getElementById(cfg.avansTipId);
        const avansLabelEl = document.getElementById(cfg.avansLabelId);
        const avansOsnovaEl = document.getElementById(cfg.avansOsnovaId);
        const datumPotpisaWrap = document.getElementById(cfg.datumPotpisaWrapId);
        const avansPreview = document.getElementById(cfg.avansPreviewId);
        const garancijaTipEl = document.getElementById(cfg.garancijaTipId);
        const garancijaPctEl = document.getElementById(cfg.garancijaPctId);
        const zadrPreview = document.getElementById(cfg.zadrPreviewId);
        if (!vrednostEl) return;

        function syncAvansUi() {
            const tip = avansTipEl ? avansTipEl.value : 'procenat';
            if (avansLabelEl) {
                avansLabelEl.textContent = tip === 'iznos' ? 'Iznos' : 'Vrednost (%)';
            }
            if (avansPct) {
                if (tip === 'procenat') {
                    avansPct.setAttribute('max', '100');
                    avansPct.placeholder = 'npr. 20';
                } else {
                    avansPct.removeAttribute('max');
                    avansPct.placeholder = 'npr. 50000';
                }
            }
            const osnova = avansOsnovaEl ? avansOsnovaEl.value : 'potpisivanje_ugovora';
            if (datumPotpisaWrap) {
                // Datum zaključenja uvek vidljiv (plan avansa); naglasi kad je osnova zaključenje
                datumPotpisaWrap.classList.remove('d-none');
                const input = datumPotpisaWrap.querySelector('input[type="date"]');
                if (input) {
                    input.required = osnova === 'potpisivanje_ugovora' && !!(avansChk && avansChk.checked);
                }
            }
        }

        function sync() {
            const vrednost = parseSrAmount(vrednostEl.value || '');
            const valuta = (valutaEl && valutaEl.value) ? valutaEl.value : '';
            syncAvansUi();

            if (avansPreview) {
                const tip = avansTipEl ? avansTipEl.value : 'procenat';
                const raw = parseSrAmount(avansPct?.value || '');
                const avansChecked = !!(avansChk && avansChk.checked);
                if (!avansChecked || raw <= 0) {
                    avansPreview.textContent = '';
                } else if (tip === 'iznos') {
                    avansPreview.textContent = 'Avans: ' + formatDerivedAmount(raw, valuta || 'RSD') + ' (fiksni iznos, valuta ugovora)';
                } else if (vrednost > 0) {
                    const iznos = Math.round(vrednost * raw) / 100;
                    avansPreview.textContent = '≈ ' + formatDerivedAmount(iznos, valuta) + ' (' + raw + '% od ' + formatDerivedAmount(vrednost, valuta) + ')';
                } else {
                    avansPreview.textContent = raw + '% — unesite vrednost ugovora za izračun iznosa.';
                }
            }

            if (zadrPreview) {
                const tip = garancijaTipEl ? garancijaTipEl.value : '';
                const pct = parseSrAmount(garancijaPctEl?.value || '');
                if (tip && pct > 0 && vrednost > 0) {
                    const iznos = Math.round(vrednost * pct) / 100;
                    zadrPreview.textContent = 'Garancija: ' + pct + '% = ' + formatDerivedAmount(iznos, valuta);
                } else if (tip && pct > 0) {
                    zadrPreview.textContent = 'Garancija: ' + pct + '% — unesite vrednost ugovora.';
                } else if (tip) {
                    zadrPreview.textContent = 'Izaberite procenat garancije (0–100).';
                } else {
                    zadrPreview.textContent = '';
                }
            }
        }

        [vrednostEl, valutaEl, avansChk, avansPct, avansTipEl, avansOsnovaEl, garancijaTipEl, garancijaPctEl].forEach(function (el) {
            if (!el) return;
            el.addEventListener('input', sync);
            el.addEventListener('change', sync);
        });
        sync();
        return sync;
    }

    let syncUploadDerivedPreview = bindUgovorDerivedPreview({
        vrednostId: 'ugovor_vrednost',
        valutaId: 'ugovor_valuta',
        avansChkId: 'ugovor_avans',
        avansPctId: 'ugovor_avans_iznos',
        avansTipId: 'ugovor_avans_tip',
        avansLabelId: 'ugovor_avans_iznos_label',
        avansOsnovaId: 'ugovor_avans_osnova_datuma',
        datumPotpisaWrapId: 'ugovor_datum_potpisivanja_wrap',
        avansPreviewId: 'ugovor_avans_preview',
        garancijaTipId: 'ugovor_garancija_tip',
        garancijaPctId: 'ugovor_garancija_procenat',
        zadrPreviewId: 'ugovor_zadrzavanje_preview',
    });
    let syncEditDerivedPreview = bindUgovorDerivedPreview({
        vrednostId: 'edit_vrednost',
        valutaId: 'edit_valuta',
        avansChkId: 'edit_avans',
        avansPctId: 'edit_avans_iznos',
        avansTipId: 'edit_avans_tip',
        avansLabelId: 'edit_avans_iznos_label',
        avansOsnovaId: 'edit_avans_osnova_datuma',
        datumPotpisaWrapId: 'edit_datum_potpisivanja_wrap',
        avansPreviewId: 'edit_avans_preview',
        garancijaTipId: 'edit_garancija_tip',
        garancijaPctId: 'edit_garancija_procenat',
        zadrPreviewId: 'edit_zadrzavanje_preview',
    });

    let selectedOdobrenaFileId = null;

    const bezPlanaSelect = document.getElementById('bez_plana_odobrena_select');
    const bezPlanaSearch = document.getElementById('bez_plana_search');
    const hidPonudaDokumentId = document.getElementById('ponuda_dokument_id');
    const hidPlanOdobrenaFileId = document.getElementById('plan_odobrena_file_id');
    const odobrenaPlanBlock = document.getElementById('odobrena_ponuda_block');

    function syncBezPlanaHiddenFields() {
        if (!bezPlanaSelect) return false;
        const opt = bezPlanaSelect.options[bezPlanaSelect.selectedIndex];
        if (hidPonudaDokumentId) hidPonudaDokumentId.value = '';
        if (hidPlanOdobrenaFileId) hidPlanOdobrenaFileId.value = '';
        if (!opt || !bezPlanaSelect.value) return false;
        if (opt.getAttribute('data-kind') === 'pd' && hidPonudaDokumentId) {
            hidPonudaDokumentId.value = opt.getAttribute('data-doc-id') || '';
            return !!hidPonudaDokumentId.value;
        }
        if (opt.getAttribute('data-kind') === 'pf' && hidPlanOdobrenaFileId) {
            hidPlanOdobrenaFileId.value = opt.getAttribute('data-file-id') || '';
            return !!hidPlanOdobrenaFileId.value;
        }
        return false;
    }

    function fillFromBezPlanaOdobrena() {
        if (!bezPlanaSelect) return;
        const opt = bezPlanaSelect.options[bezPlanaSelect.selectedIndex];
        if (!opt || !bezPlanaSelect.value) {
            syncBezPlanaHiddenFields();
            syncHeaderBadges();
            return;
        }
        syncBezPlanaHiddenFields();

        // Ako je izabran PF koji već ima plan, opciono ga označi (bez fillFromPlan — podaci idu sa ponude)
        const linkedPlanId = opt.getAttribute('data-plan-id') || '';
        const planSelEl = document.getElementById('plan_id');
        if (linkedPlanId && planSelEl && !planSelEl.value) {
            planSelEl.value = linkedPlanId;
            if (typeof setPickedPlanVisual === 'function') setPickedPlanVisual(linkedPlanId);
        }

        const vrednost = (opt.getAttribute('data-vrednost') || '').toString().trim();
        const valuta = (opt.getAttribute('data-valuta') || '').toString().trim().toUpperCase();
        const partnerId = (opt.getAttribute('data-partner-id') || '').toString().trim();
        const partnerName = (opt.getAttribute('data-partner-name') || '').toString().trim();

        const vrednostEl = document.getElementById('ugovor_vrednost');
        const valutaEl = document.getElementById('ugovor_valuta');
        const supEl = document.getElementById('supplier_id');
        const kooperantInput = document.getElementById('kooperant_search');

        // Uvek prepiši partnera i vrednost iz odabrane odobrene ponude
        if (vrednostEl) {
            const n = parseSrAmount(vrednost);
            vrednostEl.value = n > 0 ? formatSrAmount(n) : (vrednost || '');
            vrednostEl.dataset.autofilled = '1';
            try { vrednostEl.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
        }
        if (valutaEl) {
            valutaEl.value = (valuta === 'EUR' || valuta === 'RSD') ? valuta : '';
            valutaEl.dataset.autofilled = '1';
            try { valutaEl.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {}
        }
        if (supEl) {
            supEl.value = partnerId;
            if (partnerId) supEl.dataset.autofilled = '1';
            else delete supEl.dataset.autofilled;
        }
        if (kooperantInput) {
            kooperantInput.value = partnerName;
            if (partnerName) kooperantInput.dataset.autofilled = '1';
            else delete kooperantInput.dataset.autofilled;
            try { kooperantInput.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
        }

        syncHeaderBadges();
        if (typeof syncUploadDerivedPreview === 'function') syncUploadDerivedPreview();
    }

    if (bezPlanaSelect) {
        bezPlanaSelect.addEventListener('change', fillFromBezPlanaOdobrena);
        // size=8 lista: i klik na već izabranu opciju treba da popuni polja
        bezPlanaSelect.addEventListener('click', function () {
            if (bezPlanaSelect.value) fillFromBezPlanaOdobrena();
        });
    }
    if (bezPlanaSearch && bezPlanaSelect) {
        bezPlanaSearch.addEventListener('input', function () {
            const q = (this.value || '').trim().toLowerCase();
            Array.from(bezPlanaSelect.querySelectorAll('option')).forEach(function (opt, idx) {
                if (idx === 0) return;
                const blob = (opt.getAttribute('data-search') || opt.textContent || '').toLowerCase();
                opt.hidden = !!(q && !blob.includes(q));
            });
        });
    }

    // Autofill ugovor fields from selected plan stavka
    const planSelect = document.getElementById('plan_id');
    const docTypeInput = document.getElementById('doc_type');

    const modeBadge = document.getElementById('modeBadge');
    const selectedPlanBadge = document.getElementById('selectedPlanBadge');
    const selectedOdobrenaBadge = document.getElementById('selectedOdobrenaBadge');
    const selectedKooperantBadge = document.getElementById('selectedKooperantBadge');
    const uploadBtn = document.getElementById('uploadBtn');
    const uploadMsg = document.getElementById('uploadMsg');

    function syncHeaderBadges() {
        const pid = planSelect ? (planSelect.value || '') : '';
        const planOpt = (planSelect && planSelect.selectedIndex >= 0) ? planSelect.options[planSelect.selectedIndex] : null;
        const planText = planOpt ? (planOpt.textContent || '').trim() : '';

        let odText = '';
        if (bezPlanaSelect && bezPlanaSelect.value) {
            const bopt = bezPlanaSelect.options[bezPlanaSelect.selectedIndex];
            odText = bopt ? (bopt.textContent || '').trim() : '';
        } else {
            const odSel = document.getElementById('odobrena_ponuda_file_id');
            const odOpt = (odSel && odSel.selectedIndex >= 0) ? odSel.options[odSel.selectedIndex] : null;
            odText = odOpt && (odSel.value || '') ? (odOpt.textContent || '').trim() : '';
        }

        const kooperantInput = document.getElementById('kooperant_search');
        const kooperantText = (kooperantInput && kooperantInput.value) ? kooperantInput.value.trim() : '';

        if (modeBadge) {
            modeBadge.textContent = pid ? 'Režim: Ugovor' : 'Režim: Ugovor (nova stavka plana)';
            modeBadge.className = pid ? 'badge bg-secondary' : 'badge bg-info text-dark';
        }
        if (selectedPlanBadge) {
            selectedPlanBadge.textContent = pid
                ? ('Stavka plana: ' + planText)
                : 'Stavka plana: (kreira se nova)';
        }
        if (selectedOdobrenaBadge) selectedOdobrenaBadge.textContent = 'Odobrena ponuda: ' + (odText || '—');
        if (selectedKooperantBadge) selectedKooperantBadge.textContent = 'Kooperant: ' + (kooperantText || '—');

        if (odobrenaPlanBlock) {
            // Uvek sakriven — odobrena se bira iz glavne liste (PD/PF)
            odobrenaPlanBlock.classList.add('d-none');
        }

        const fileInput = document.querySelector('#uploadForm input[type="file"][name="file"]');
        const hasFile = !!(fileInput && fileInput.files && fileInput.files.length > 0);
        const hasOdobrena = !!(bezPlanaSelect && bezPlanaSelect.value)
            || !!(pid && document.getElementById('odobrena_ponuda_file_id') && document.getElementById('odobrena_ponuda_file_id').value);
        const canUpload = hasFile && hasOdobrena;
        if (uploadBtn) {
            uploadBtn.classList.toggle('btn-primary', canUpload);
            uploadBtn.classList.toggle('btn-outline-secondary', !canUpload);
            uploadBtn.setAttribute('aria-disabled', canUpload ? 'false' : 'true');
        }
        if (uploadMsg && !canUpload) {
            const parts = [];
            if (!hasOdobrena) parts.push('odobrenu ponudu');
            if (!hasFile) parts.push('datoteku');
            if (parts.length && !(uploadMsg.dataset.userBusy === '1')) {
                uploadMsg.textContent = 'Još treba: ' + parts.join(', ') + '.';
                uploadMsg.className = 'ms-2 align-self-center small text-muted';
            }
        }
    }
    function fillFromPlan() {
        if (!planSelect) return;
        const opt = planSelect.options[planSelect.selectedIndex];
        if (!opt) return;
        // Ako nije izabrana stavka plana, zadrži podatke sa odobrene ponude
        if (!planSelect.value) {
            if (bezPlanaSelect && bezPlanaSelect.value) {
                fillFromBezPlanaOdobrena();
            }
            syncHeaderBadges();
            return;
        }
        const vrednost = opt.getAttribute('data-vrednost') || '';
        const valuta = opt.getAttribute('data-valuta') || '';
        const pocetak = opt.getAttribute('data-pocetak') || '';
        const kraj = opt.getAttribute('data-kraj') || '';
        const uslovi = opt.getAttribute('data-uslovi') || '';
        const napomene = opt.getAttribute('data-napomene') || '';
        const partnerId = opt.getAttribute('data-partner-id') || '';
        const partnerName = opt.getAttribute('data-partner-name') || '';

        const vrednostEl = document.getElementById('ugovor_vrednost');
        const valutaEl = document.getElementById('ugovor_valuta');
        const pocEl = document.getElementById('ugovor_pocetak');
        const krajEl = document.getElementById('ugovor_kraj');
        const usloviEl = document.getElementById('ugovor_uslovi');
        const napEl = document.getElementById('ugovor_napomene');
        const supEl = document.getElementById('supplier_id');
        const kooperantInput = document.getElementById('kooperant_search');

        // On plan pick: prefill from plan only when plan has values (ne briši podatke sa odobrene ponude)
        if (vrednostEl && vrednost !== '') {
            const n = parseSrAmount(vrednost);
            vrednostEl.value = n > 0 ? formatSrAmount(n) : vrednost;
            vrednostEl.dataset.autofilled = '1';
        }
        if (valutaEl) {
            const v = (valuta || '').toString().trim().toUpperCase();
            // Only allow known values from select, otherwise keep "(preuzmi sa plana)"
            if (v === 'EUR' || v === 'RSD') {
                valutaEl.value = v;
                valutaEl.dataset.autofilled = '1';
            }
        }
        if (pocEl && pocetak && (pocEl.value === '' || pocEl.dataset.autofilled === '1')) { pocEl.value = pocetak; pocEl.dataset.autofilled = '1'; }
        if (krajEl && kraj && (krajEl.value === '' || krajEl.dataset.autofilled === '1')) { krajEl.value = kraj; krajEl.dataset.autofilled = '1'; }
        if (usloviEl && uslovi && (usloviEl.value === '' || usloviEl.dataset.autofilled === '1')) { usloviEl.value = uslovi; usloviEl.dataset.autofilled = '1'; }
        if (napEl && napomene && (napEl.value === '' || napEl.dataset.autofilled === '1')) { napEl.value = napomene; napEl.dataset.autofilled = '1'; }

        // Kooperant / Dobavljač: preuzmi sa plana samo ako plan ima partnera
        if (supEl && partnerId && (!supEl.value || supEl.dataset.autofilled === '1')) {
            supEl.value = partnerId;
            supEl.dataset.autofilled = '1';
        }
        if (kooperantInput && partnerName && (!kooperantInput.value || kooperantInput.dataset.autofilled === '1')) {
            kooperantInput.value = partnerName;
            kooperantInput.dataset.autofilled = '1';
        }

        syncHeaderBadges();
        if (typeof syncUploadDerivedPreview === 'function') syncUploadDerivedPreview();
    }
    if (planSelect) {
        planSelect.addEventListener('change', fillFromPlan);
        fillFromPlan();
    }

    // Plan picker UI (non-dropdown)
    const planSearch = document.getElementById('plan_search');
    const planPickButtons = Array.from(document.querySelectorAll('.plan-pick'));
    function setPickedPlanVisual(planId) {
        planPickButtons.forEach(function (b) {
            const btnPlanId = b.getAttribute('data-plan-id') || '';
            const isActive = btnPlanId === String(planId || '');
            b.classList.toggle('btn-outline-secondary', !isActive && btnPlanId !== '');
            b.classList.toggle('btn-outline-dark', !isActive && btnPlanId === '');
            b.classList.toggle('btn-primary', isActive);
        });
    }
    function pickPlan(planId) {
        if (!planSelect) return;
        if (docTypeInput) docTypeInput.value = 'ugovor';

        planSelect.value = planId || '';
        // Explicitly run autofill + filtering (do not rely only on change event)
        try {
            planSelect.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (e) {}
        try { fillFromPlan(); } catch (e) {}
        try { filterOdobrenaOptions(); } catch (e) {}
        setPickedPlanVisual(planId);
        // keep approved-offer options in sync with chosen plan
        if (typeof filterOdobrenaOptions === 'function') {
            filterOdobrenaOptions();
        }
        syncHeaderBadges();
    }
    planPickButtons.forEach(function (b) {
        b.addEventListener('click', function () {
            const planId = this.getAttribute('data-plan-id') || '';
            pickPlan(planId);
        });
    });
    if (planSearch) {
        planSearch.addEventListener('input', function () {
            const q = (this.value || '').trim().toLowerCase();
            planPickButtons.forEach(function (b) {
                const planId = b.getAttribute('data-plan-id') || '';
                if (planId === '') {
                    b.style.display = '';
                    return;
                }
                const blob = (b.getAttribute('data-search') || '').toLowerCase();
                b.style.display = (!q || blob.includes(q)) ? '' : 'none';
            });
        });
    }

    // If there is already a selected plan (e.g. browser restores state), sync highlight
    if (planSelect) {
        setPickedPlanVisual(planSelect.value || '');
    } else {
        setPickedPlanVisual('');
    }

    // Aneks modal: populate hidden inputs from clicked button
    const anexModalEl = document.getElementById('anexModal');
    if (anexModalEl) {
        anexModalEl.addEventListener('show.bs.modal', function (event) {
            const trigger = event.relatedTarget;
            if (!trigger) return;
            const planId = trigger.getAttribute('data-plan-id') || '';
            const ugovorId = trigger.getAttribute('data-ugovor-id') || '';
            const partnerName = trigger.getAttribute('data-partner-name') || '';

            const planInput = document.getElementById('anex_plan_id');
            const ugovorInput = document.getElementById('anex_ugovor_id');
            if (planInput) planInput.value = planId;
            if (ugovorInput) ugovorInput.value = ugovorId;

            const sub = document.getElementById('anexModalSubtitle');
            if (sub) sub.textContent = (partnerName ? partnerName + ' — ' : '') + (ugovorId ? ('Ugovor #' + ugovorId) : '—');
        });
    }

    // Fallback autofill from selected approved-offer file (when plan has no partner set)
    const odobrenaSelectAuto = document.getElementById('odobrena_ponuda_file_id');
    function fillKooperantFromOdobrena() {
        if (!odobrenaSelectAuto) return;
        // If plan already has partner set, do not override kooperant from approved-offer
        if (planSelect && planSelect.options && planSelect.selectedIndex >= 0) {
            const planOpt = planSelect.options[planSelect.selectedIndex];
            if (planOpt) {
                const planPartnerId = planOpt.getAttribute('data-partner-id') || '';
                const planPartnerName = planOpt.getAttribute('data-partner-name') || '';
                if (planPartnerId || planPartnerName) {
                    return;
                }
            }
        }
        const opt = odobrenaSelectAuto.options[odobrenaSelectAuto.selectedIndex];
        if (!opt) return;
        const partnerId = opt.getAttribute('data-partner-id') || '';
        const partnerName = opt.getAttribute('data-partner-name') || '';
        const supEl = document.getElementById('supplier_id');
        const kooperantInput = document.getElementById('kooperant_search');

        if (supEl && (!supEl.value || supEl.dataset.autofilled === '1')) {
            if (partnerId) {
                supEl.value = partnerId;
                supEl.dataset.autofilled = '1';
            } else if (supEl.dataset.autofilled === '1') {
                supEl.value = '';
                delete supEl.dataset.autofilled;
            }
        }
        if (kooperantInput && (!kooperantInput.value || kooperantInput.dataset.autofilled === '1')) {
            if (partnerName) {
                kooperantInput.value = partnerName;
                kooperantInput.dataset.autofilled = '1';
            } else if (kooperantInput.dataset.autofilled === '1') {
                kooperantInput.value = '';
                delete kooperantInput.dataset.autofilled;
            }
        }

        syncHeaderBadges();
    }
    if (odobrenaSelectAuto) {
        odobrenaSelectAuto.addEventListener('change', fillKooperantFromOdobrena);
    }

    // 1) Odobrena ponuda — izbor dokumenta i čuvanje veze sa stavkama dinamike
    document.querySelectorAll('.btn-select-odobrena').forEach(function(b){
        b.addEventListener('click', function(){
            selectedOdobrenaFileId = this.dataset.id;
            document.querySelectorAll('.btn-select-odobrena').forEach(x => x.classList.remove('btn-primary'));
            this.classList.add('btn-primary');
            var msg = document.getElementById('odobrenaSelectedMsg');
            if (msg) msg.textContent = 'Izabran dokument (plan_id: ' + (this.dataset.planId || '-') + ')';
            var btn = document.getElementById('linkOdobrenaBtn');
            if (btn) btn.disabled = !selectedOdobrenaFileId;
        });
    });
    var dinamikaSearchOdobrenaEl = document.getElementById('dinamikaSearchOdobrena');
    if (dinamikaSearchOdobrenaEl) {
        dinamikaSearchOdobrenaEl.addEventListener('input', function(){
            var q = this.value.trim().toLowerCase();
            document.querySelectorAll('.dinamika-row-odobrena').forEach(function(r){
                var s = (r.dataset.s || ''); var o = (r.dataset.o || '');
                r.style.display = (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }
    var linkOdobrenaBtn = document.getElementById('linkOdobrenaBtn');
    if (linkOdobrenaBtn) {
        linkOdobrenaBtn.addEventListener('click', async function(){
            if (!selectedOdobrenaFileId) { alert('Izaberite dokument odobrene ponude.'); return; }
            var checked = Array.from(document.querySelectorAll('.dinamika-checkbox-odobrena:checked')).map(function(c){ return c.value; });
            if (checked.length === 0) { alert('Izaberite bar jednu stavku dinamike.'); return; }
            var fd = new FormData();
            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : (document.querySelector('#uploadForm input[name="_token"]') || {}).value;
            if (!csrfToken) { alert('CSRF token nije pronađen. Osvežite stranicu.'); return; }
            fd.append('_token', csrfToken);
            fd.append('odobrena_file_id', selectedOdobrenaFileId);
            checked.forEach(function(i){ fd.append('dinamika_ids[]', i); });
            var msgEl = document.getElementById('linkOdobrenaMsg');
            try {
                if (msgEl) msgEl.textContent = 'Čuvanje...';
                var res = await fetch('{{ route("plan.podugovaranja.linkOdobrena", [$project->id]) }}', { method: 'POST', body: fd, credentials: 'same-origin' });
                if (!res.ok) throw new Error('Save failed');
                if (msgEl) msgEl.textContent = 'Veza sačuvana';
                setTimeout(function(){ location.reload(); }, 600);
            } catch (e) {
                console.error(e);
                if (msgEl) msgEl.textContent = 'Greška pri čuvanju';
            }
        });
    }

    // Kooperant: pretraga po nazivu, u formu se šalje id (supplier_id)
    var kooperantInput = document.getElementById('kooperant_search');
    var supplierIdInput = document.getElementById('supplier_id');
    var kooperantDropdown = document.getElementById('kooperant_dropdown');
    var kooperantTimer = null;
    if (kooperantInput && supplierIdInput && kooperantDropdown) {
        kooperantInput.addEventListener('input', function() {
            var q = this.value.trim();
            kooperantDropdown.innerHTML = '';
            kooperantDropdown.style.display = 'none';
            if (kooperantTimer) clearTimeout(kooperantTimer);
            if (q.length < 2) { supplierIdInput.value = ''; return; }
            supplierIdInput.value = '';
            kooperantTimer = setTimeout(function() {
                fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(q))
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        kooperantDropdown.innerHTML = '';
                        if (!Array.isArray(data) || data.length === 0) return;
                        data.forEach(function(item) {
                            var a = document.createElement('a');
                            a.href = '#';
                            a.className = 'list-group-item list-group-item-action';
                            a.textContent = (item.naziv || '') + (item.pib ? ` (${window.partnerPoreznaOznaka(item)}: ${item.pib})` : '');
                            a.dataset.id = item.id;
                            a.dataset.naziv = item.naziv || '';
                            a.addEventListener('click', function(e) {
                                e.preventDefault();
                                supplierIdInput.value = this.dataset.id;
                                kooperantInput.value = this.dataset.naziv;
                                kooperantDropdown.style.display = 'none';
                            });
                            kooperantDropdown.appendChild(a);
                        });
                        kooperantDropdown.style.display = 'block';
                    }).catch(function() {});
            }, 250);
        });
        document.addEventListener('click', function(e) {
            if (!e.target.closest('#kooperant_dropdown') && e.target !== kooperantInput) kooperantDropdown.style.display = 'none';
        });
    }

    function uploadMissingFields() {
        const missing = [];
        const fileInput = document.querySelector('#uploadForm input[type="file"][name="file"]');
        const hasFile = !!(fileInput && fileInput.files && fileInput.files.length > 0);
        const hasOdobrena = !!(bezPlanaSelect && bezPlanaSelect.value)
            || !!(planSelect && planSelect.value && document.getElementById('odobrena_ponuda_file_id') && document.getElementById('odobrena_ponuda_file_id').value);
        if (!hasOdobrena) missing.push('odobrenu ponudu');
        if (!hasFile) missing.push('datoteku ugovora');
        return missing;
    }

    function appendUploadCheckboxes(fd) {
        ['avans','bznr','otpad'].forEach(function (name) {
            const el = document.querySelector('#uploadForm input[name="' + name + '"]');
            fd.set(name, el && el.checked ? '1' : '0');
        });
    }

    if (uploadBtn && uploadBtn.dataset.uploadBound !== '1') {
        uploadBtn.addEventListener('click', async function () {
            const uploadMsg = document.getElementById('uploadMsg');
            const form = document.getElementById('uploadForm');
            if (!form) {
                if (uploadMsg) uploadMsg.textContent = 'Forma za upload nije pronađena.';
                return;
            }

            if (typeof filterOdobrenaOptions === 'function') {
                try { filterOdobrenaOptions(); } catch (e) {}
            }
            syncBezPlanaHiddenFields();

            const missing = uploadMissingFields();
            if (missing.length > 0) {
                const msg = 'Popunite: ' + missing.join(', ') + '.';
                if (uploadMsg) {
                    uploadMsg.dataset.userBusy = '1';
                    uploadMsg.textContent = msg;
                    uploadMsg.className = 'ms-2 align-self-center small fw-semibold text-danger';
                }
                alert(msg);
                return;
            }

            const fd = new FormData(form);
            appendUploadCheckboxes(fd);
            fd.append('_ajax', '1');

            const prevLabel = uploadBtn.textContent;
            uploadBtn.textContent = 'Šaljem...';
            if (uploadMsg) {
                uploadMsg.dataset.userBusy = '1';
                uploadMsg.textContent = 'Upload u toku...';
                uploadMsg.className = 'ms-2 align-self-center small fw-semibold text-primary';
            }

            try {
                const uploadUrl = window.__planPodugUploadUrl || @json(route('plan.podugovaranja.upload', $project->id));
                const res = await fetch(uploadUrl, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });

                const ct = (res.headers.get('content-type') || '').toLowerCase();
                const j = ct.includes('application/json')
                    ? await res.json().catch(function () { return null; })
                    : null;

                if (!res.ok || !(j && j.success)) {
                    let errMsg = (j && (j.error || j.message)) || '';
                    if (!errMsg && j && j.errors) {
                        errMsg = Object.values(j.errors).flat().join(' ');
                    }
                    if (!errMsg && res.status === 419) {
                        errMsg = 'Sesija je istekla — osvežite stranicu (F5) i pokušajte ponovo.';
                    }
                    if (!errMsg && !j && res.ok) {
                        errMsg = 'Neočekivan odgovor servera (nije JSON). Osvežite stranicu.';
                    }
                    throw new Error(errMsg || ('Greška ' + res.status));
                }

                if (uploadMsg) uploadMsg.textContent = 'Upload uspešan. Osvežavanje...';
                setTimeout(function () { location.reload(); }, 500);
            } catch (e) {
                console.error(e);
                if (uploadMsg) {
                    uploadMsg.textContent = 'Greška pri uploadu: ' + (e && e.message ? e.message : 'nepoznata');
                }
            } finally {
                uploadBtn.textContent = prevLabel;
                if (uploadMsg) delete uploadMsg.dataset.userBusy;
                syncHeaderBadges();
            }
        });

        const uploadFormEl = document.getElementById('uploadForm');
        if (uploadFormEl) {
            uploadFormEl.addEventListener('submit', function (e) {
                e.preventDefault();
                uploadBtn.click();
            });
        }
    } else {
        console.error('uploadBtn nije pronađen — proverite da li se učitava skripta stranice.');
    }

    window.uploadUgovorPodugovaranja = function () {
        if (uploadBtn) uploadBtn.click();
    };

    // Filter odobrene ponude prema izabranoj stavci plana
    const odobrenaSelect = document.getElementById('odobrena_ponuda_file_id');
    function filterOdobrenaOptions() {
        if (!planSelect || !odobrenaSelect) return;
        const pid = planSelect.value || '';
        const eligibleIds = (window.__eligibleOdobrenaByPlan && pid)
            ? (window.__eligibleOdobrenaByPlan[pid] || window.__eligibleOdobrenaByPlan[String(pid)] || [])
            : [];
        const eligibleSet = new Set(eligibleIds.map(function (id) { return String(id); }));

        const opts = Array.from(odobrenaSelect.querySelectorAll('option'));
        opts.forEach(function(opt, idx){
            if (idx === 0) return;
            const planId = opt.getAttribute('data-plan-id') || '';
            const taken = opt.getAttribute('data-taken') === '1';
            const matchesPlan = !pid || planId === pid;
            const matchesSaglasnostKategorija = !pid || eligibleSet.has(String(opt.value));
            opt.hidden = !matchesPlan || taken || (pid && !matchesSaglasnostKategorija);
            opt.disabled = taken || (pid && !matchesSaglasnostKategorija);
        });

        const visibleEligible = opts.filter(function (o, i) {
            return i > 0 && o.value && !o.hidden && !o.disabled;
        });

        const autoLabel = document.getElementById('odobrena_auto_label');
        const hint = document.getElementById('odobrena_ponuda_hint');
        const autoId = (window.__autoOdobrenaByPlanId && pid)
            ? (window.__autoOdobrenaByPlanId[pid] || window.__autoOdobrenaByPlanId[String(pid)])
            : null;

        if (!pid) {
            odobrenaSelect.value = '';
            if (autoLabel) { autoLabel.classList.add('d-none'); autoLabel.textContent = ''; }
            if (hint) hint.textContent = 'Izaberite stavku plana — traži se odobrena ponuda sa saglasnošću za iste kategorije radova.';
            odobrenaSelect.classList.remove('d-none');
        } else if (autoId) {
            odobrenaSelect.value = String(autoId);
            const chosen = opts.find(function (o) { return o.value === String(autoId); });
            if (autoLabel) {
                autoLabel.textContent = 'Automatski izabrana odobrena ponuda (saglasnost, kategorije radova): ' + ((chosen && chosen.textContent) ? chosen.textContent.trim() : ('#' + autoId));
                autoLabel.classList.remove('d-none');
            }
            if (hint) hint.textContent = 'Jedina odobrena ponuda sa saglasnošću za kategorije ove stavke plana.';
            odobrenaSelect.classList.add('d-none');
        } else if (visibleEligible.length > 1) {
            const cur = odobrenaSelect.value;
            if (!visibleEligible.some(function (o) { return o.value === cur; })) {
                odobrenaSelect.value = visibleEligible[0].value;
            }
            if (autoLabel) { autoLabel.classList.add('d-none'); autoLabel.textContent = ''; }
            if (hint) hint.textContent = 'Više odobrenih ponuda odgovara kategorijama — izaberite tačnu (saglasnost, 1:1).';
            odobrenaSelect.classList.remove('d-none');
        } else {
            odobrenaSelect.value = '';
            if (autoLabel) { autoLabel.classList.add('d-none'); autoLabel.textContent = ''; }
            if (hint) hint.textContent = visibleEligible.length === 0
                ? 'Nema odobrene ponude za ovu stavku (proverite odobrenu listu na planu ugovaranja ili Ažuriranje odobrene ponude).'
                : 'Izaberite odobrenu ponudu ručno.';
            odobrenaSelect.classList.remove('d-none');
        }

        fillKooperantFromOdobrena();
        syncHeaderBadges();
    }
    if (planSelect) planSelect.addEventListener('change', filterOdobrenaOptions);
    filterOdobrenaOptions();
    window.filterOdobrenaOptions = filterOdobrenaOptions;

    // keep header + upload state in sync
    const fileInputEl = document.querySelector('#uploadForm input[type="file"][name="file"]');
    if (fileInputEl) fileInputEl.addEventListener('change', syncHeaderBadges);
    const odSel = document.getElementById('odobrena_ponuda_file_id');
    if (odSel) odSel.addEventListener('change', syncHeaderBadges);
    const kooperantInputEl2 = document.getElementById('kooperant_search');
    if (kooperantInputEl2) kooperantInputEl2.addEventListener('input', syncHeaderBadges);
    if (planSelect) planSelect.addEventListener('change', syncHeaderBadges);
    syncHeaderBadges();

    // === Modal: Izmena postojećeg ugovora ===
    const editUgovorModal = document.getElementById('editUgovorModal');
    const editUgovorForm = document.getElementById('editUgovorForm');
    const editUgovorSubtitle = document.getElementById('editUgovorSubtitle');
    const editUgovorMsg = document.getElementById('editUgovorMsg');
    const editUgovorSaveBtn = document.getElementById('editUgovorSaveBtn');

    function setEditField(id, val) {
        const el = document.getElementById(id);
        if (!el) return;
        if (el.type === 'checkbox') {
            el.checked = String(val) === '1' || val === true;
        } else {
            el.value = (val === undefined || val === null) ? '' : val;
        }
    }

    function filterEditOdobrenaOptions(preferredValue) {
        const editPlan = document.getElementById('edit_plan_id');
        const editOdobrena = document.getElementById('edit_odobrena_ponuda_file_id');
        if (!editPlan || !editOdobrena) return;
        const pid = editPlan.value || '';
        const opts = Array.from(editOdobrena.querySelectorAll('option'));
        opts.forEach(function(opt, idx){
            if (idx === 0) return;
            const planId = opt.getAttribute('data-plan-id') || '';
            // Uvek prikaži trenutno vezanu odobrenu ponudu, čak i ako filter plana nije poklopio.
            const keepPreferred = preferredValue && String(opt.value) === String(preferredValue);
            opt.hidden = !!pid && planId !== pid && !keepPreferred;
        });
        if (preferredValue) {
            editOdobrena.value = preferredValue;
        }
        const selected = editOdobrena.options[editOdobrena.selectedIndex];
        if (!editOdobrena.value || (selected && selected.hidden)) {
            const preferredOpt = preferredValue
                ? opts.find(function (o) { return String(o.value) === String(preferredValue); })
                : null;
            if (preferredOpt) {
                preferredOpt.hidden = false;
                editOdobrena.value = preferredOpt.value;
            } else {
                const firstVisible = opts.find((o, i) => i > 0 && !o.hidden);
                editOdobrena.value = firstVisible ? firstVisible.value : '';
            }
        }
    }

    function fillEditUgovorFormFromButton(btn) {
        if (!btn || !editUgovorForm) return;
        const ugovorId = btn.getAttribute('data-ugovor-id') || '';
        const planId = btn.getAttribute('data-plan-id') || '';
        const odobrenaFileId = btn.getAttribute('data-odobrena-ponuda-file-id') || '';
        const partnerId = btn.getAttribute('data-partner-id') || '';
        const partnerName = btn.getAttribute('data-partner-name') || '';
        const ugovorUrl = btn.getAttribute('data-ugovor-url') || '';

        const projectId = {{ (int) $project->id }};
        editUgovorForm.action = '/projects/' + projectId + '/plan-podugovaranja/ugovor/' + encodeURIComponent(ugovorId) + '/update';

        if (editUgovorSubtitle) editUgovorSubtitle.textContent = partnerName ? ('Ugovor #' + ugovorId + ' — ' + partnerName) : ('Ugovor #' + ugovorId);
        if (editUgovorMsg) editUgovorMsg.textContent = '';
        const currentFileEl = document.getElementById('editCurrentUgovorFile');
        if (currentFileEl) {
            currentFileEl.innerHTML = ugovorUrl
                ? 'Trenutni dokument: <a href="' + ugovorUrl + '" target="_blank" rel="noopener">otvori ugovor</a>'
                : 'Trenutni dokument: nije povezan';
        }
        const editFile = document.getElementById('edit_file');
        if (editFile) editFile.value = '';

        // Prvo plan, pa odobrena (filter zavisi od plana)
        const editPlan = document.getElementById('edit_plan_id');
        if (editPlan && planId) {
            // Ako opcija ne postoji, dodaj privremenu da select ne ostane prazan
            let planOpt = Array.from(editPlan.options).find(function (o) { return String(o.value) === String(planId); });
            if (!planOpt) {
                planOpt = document.createElement('option');
                planOpt.value = planId;
                planOpt.textContent = 'Plan #' + planId + (partnerName ? (' — ' + partnerName) : '');
                editPlan.appendChild(planOpt);
            }
        }
        setEditField('edit_plan_id', planId);
        filterEditOdobrenaOptions(odobrenaFileId);
        setEditField('edit_supplier_id', partnerId);
        setEditField('edit_kooperant_search', partnerName);

        const rawVrednost = btn.getAttribute('data-vrednost') || '';
        const nVrednost = parseSrAmount(rawVrednost);
        setEditField('edit_vrednost', nVrednost > 0 ? formatSrAmount(nVrednost) : rawVrednost);
        setEditField('edit_valuta', btn.getAttribute('data-valuta'));
        setEditField('edit_pocetak', btn.getAttribute('data-pocetak'));
        setEditField('edit_kraj', btn.getAttribute('data-kraj'));
        setEditField('edit_uslovi', btn.getAttribute('data-uslovi-placanja'));
        setEditField('edit_napomene', btn.getAttribute('data-napomene'));

        const avansPctRaw = btn.getAttribute('data-avans-iznos') || '';
        const avansPct = parseSrAmount(avansPctRaw);
        const avansFlag = btn.getAttribute('data-avans') === '1' || avansPct > 0;
        const avansTip = btn.getAttribute('data-avans-tip') || 'procenat';
        const avansOsnova = btn.getAttribute('data-avans-osnova-datuma') || 'potpisivanje_ugovora';        setEditField('edit_avans', avansFlag ? '1' : '0');
        setEditField('edit_avans_tip', avansTip);
        setEditField('edit_avans_iznos', avansPct > 0 ? String(avansPct) : (avansPctRaw || ''));
        setEditField('edit_avans_osnova_datuma', avansOsnova);
        setEditField('edit_datum_potpisivanja', btn.getAttribute('data-datum-potpisivanja') || '');
        setEditField('edit_bznr', btn.getAttribute('data-bznr'));
        setEditField('edit_otpad', btn.getAttribute('data-otpad'));

        const instrument = btn.getAttribute('data-bankarska-garancija') === '1'
            ? 'bankarska_garancija'
            : (btn.getAttribute('data-menica') === '1' ? 'menica' : '');
        document.querySelectorAll('#editUgovorForm input[name="garancija_instrument"]').forEach(function (el) {
            el.checked = el.value === instrument;
        });
        const garTip = btn.getAttribute('data-dobro-izvrsenje-posla') === '1'
            ? 'dobro_izvrsenje_posla'
            : (btn.getAttribute('data-garancija-garantni-rok') === '1'
                ? 'garancija_garantni_rok'
                : (btn.getAttribute('data-depozit') === '1' ? 'depozit' : ''));
        setEditField('edit_garancija_tip', garTip);
        const garPctRaw = btn.getAttribute('data-garancija-procenat') || '';
        const garPct = parseSrAmount(garPctRaw);
        setEditField('edit_garancija_procenat', garPct > 0 ? String(garPct) : (garPctRaw || ''));
        if (typeof syncEditDerivedPreview === 'function') syncEditDerivedPreview();
    }

    function fillEditKooperantFromOdobrena() {
        const editOdobrena = document.getElementById('edit_odobrena_ponuda_file_id');
        const supplierInput = document.getElementById('edit_supplier_id');
        const kooperantInput = document.getElementById('edit_kooperant_search');
        if (!editOdobrena || !supplierInput || !kooperantInput) return;
        const opt = editOdobrena.options[editOdobrena.selectedIndex];
        if (!opt || !editOdobrena.value) return;
        const partnerId = opt.getAttribute('data-partner-id') || '';
        const partnerName = opt.getAttribute('data-partner-name') || '';
        if (partnerId) supplierInput.value = partnerId;
        if (partnerName) kooperantInput.value = partnerName;
    }

    function setupEditKooperantSearch() {
        const input = document.getElementById('edit_kooperant_search');
        const idInput = document.getElementById('edit_supplier_id');
        const dropdown = document.getElementById('edit_kooperant_dropdown');
        if (!input || !idInput || !dropdown || input.dataset.bound === '1') return;
        input.dataset.bound = '1';
        let timer = null;
        input.addEventListener('input', function() {
            const q = this.value.trim();
            dropdown.innerHTML = '';
            dropdown.style.display = 'none';
            if (timer) clearTimeout(timer);
            if (q.length < 2) { idInput.value = ''; return; }
            idInput.value = '';
            timer = setTimeout(function() {
                fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(q))
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        dropdown.innerHTML = '';
                        if (!Array.isArray(data) || data.length === 0) return;
                        data.forEach(function(item) {
                            const a = document.createElement('a');
                            a.href = '#';
                            a.className = 'list-group-item list-group-item-action';
                            a.textContent = (item.naziv || '') + (item.pib ? ` (${window.partnerPoreznaOznaka(item)}: ${item.pib})` : '');
                            a.dataset.id = item.id;
                            a.dataset.naziv = item.naziv || '';
                            a.addEventListener('click', function(e) {
                                e.preventDefault();
                                idInput.value = this.dataset.id;
                                input.value = this.dataset.naziv;
                                dropdown.style.display = 'none';
                            });
                            dropdown.appendChild(a);
                        });
                        dropdown.style.display = 'block';
                    }).catch(function() {});
            }, 250);
        });
        document.addEventListener('click', function(e) {
            if (!e.target.closest('#edit_kooperant_dropdown') && e.target !== input) dropdown.style.display = 'none';
        });
    }

    if (editUgovorModal && editUgovorForm) {
        setupEditKooperantSearch();
        const editPlan = document.getElementById('edit_plan_id');
        const editOdobrena = document.getElementById('edit_odobrena_ponuda_file_id');
        if (editPlan && editPlan.dataset.bound !== '1') {
            editPlan.dataset.bound = '1';
            editPlan.addEventListener('change', function() {
                filterEditOdobrenaOptions('');
                fillEditKooperantFromOdobrena();
            });
        }
        if (editOdobrena && editOdobrena.dataset.bound !== '1') {
            editOdobrena.dataset.bound = '1';
            editOdobrena.addEventListener('change', fillEditKooperantFromOdobrena);
        }

        editUgovorModal.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget
                || window.__pendingEditUgovorBtn
                || document.querySelector('.edit-ugovor.editing-now');
            window.__pendingEditUgovorBtn = null;
            document.querySelectorAll('.edit-ugovor.editing-now').forEach(function (el) {
                el.classList.remove('editing-now');
            });
            if (!btn) return;
            fillEditUgovorFormFromButton(btn);
        });

        const hash = window.location.hash || '';
        if (hash.startsWith('#edit-ugovor-')) {
            const targetBtn = document.querySelector(hash + '.edit-ugovor');
            if (targetBtn) {
                setTimeout(function () {
                    window.__pendingEditUgovorBtn = targetBtn;
                    targetBtn.classList.add('editing-now');
                    targetBtn.click();
                    targetBtn.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 150);
            }
        }

        editUgovorForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (!editUgovorForm.action) return;
            if (editUgovorMsg) editUgovorMsg.textContent = 'Čuvanje...';
            if (editUgovorSaveBtn) editUgovorSaveBtn.disabled = true;
            try {
                const fd = new FormData(editUgovorForm);
                // Bootstrap kosi nepokupljene checkbox-ove → forsiraj 0/1
                ['avans','bznr','otpad'].forEach(function(name){
                    const el = editUgovorForm.querySelector('input[name="' + name + '"]');
                    fd.set(name, el && el.checked ? '1' : '0');
                });
                const res = await fetch(editUgovorForm.action, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                const j = await res.json().catch(function(){ return null; });
                if (!res.ok || !(j && j.success)) {
                    let errMsg = (j && (j.error || j.message)) || ('Greška ' + res.status);
                    if (j && j.errors && typeof j.errors === 'object') {
                        const parts = [];
                        Object.keys(j.errors).forEach(function (k) {
                            const arr = j.errors[k];
                            if (Array.isArray(arr)) parts.push(arr.join(' '));
                        });
                        if (parts.length) errMsg = parts.join(' ');
                    }
                    throw new Error(errMsg);
                }
                if (editUgovorMsg) editUgovorMsg.textContent = 'Sačuvano. Osvežavanje...';
                setTimeout(function(){ location.reload(); }, 500);
            } catch (err) {
                console.error(err);
                if (editUgovorMsg) editUgovorMsg.textContent = 'Greška pri čuvanju: ' + (err && err.message ? err.message : 'nepoznata');
            } finally {
                if (editUgovorSaveBtn) editUgovorSaveBtn.disabled = false;
            }
        });
    }
}

function runInitAzuUgovaranjaPage() {
    try {
        initAzuUgovaranjaPage();
    } catch (e) {
        console.error('initAzuUgovaranjaPage:', e);
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', runInitAzuUgovaranjaPage);
} else {
    runInitAzuUgovaranjaPage();
}
</script>
@endpush

@endsection
