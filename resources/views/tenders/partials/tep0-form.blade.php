@php
    $canEditTep0 = \App\Support\TenderTep0Access::canEdit(auth()->user());
    $canViewTep0 = \App\Support\TenderTep0Access::canView(auth()->user());
@endphp
@if($canViewTep0)
<div class="col-12 mt-3">
    <div class="card border-info">
        <div class="card-header bg-info bg-opacity-10 py-2 d-flex flex-wrap align-items-center gap-2">
            <div>
                <strong>TEP 0</strong>
                <span class="text-muted small ms-2">Tender Execution Plan – verzija 0</span>
            </div>
            @if($canEditTep0)
                <span class="badge bg-warning text-dark ms-auto">Unos: admin / Rukovodilac službe tehničke pripreme</span>
            @else
                <span class="badge bg-secondary ms-auto">Samo pregled</span>
            @endif
            <span class="text-muted small w-100">Prenosi se na ličnu kartu projekta kada je tender na listi aktivnih projekata.</span>
        </div>
        <div class="card-body py-3">
            @if($canEditTep0)
            <form method="POST" action="{{ route('tenders.tep0.update', $tender) }}">
                @csrf
                @method('PUT')
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Osnovni parametri (ponuda)</label>
                        <textarea name="tep0_osnovni_parametri" class="form-control form-control-sm" rows="2">{{ old('tep0_osnovni_parametri', $tender->tep0_osnovni_parametri ?? '') }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Očekivani prihod po TEP-u (EUR)</label>
                        <textarea name="tep0_ocekivani_prihod" class="form-control form-control-sm" rows="2">{{ old('tep0_ocekivani_prihod', $tender->tep0_ocekivani_prihod ?? '') }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Očekivani trošak (EUR)</label>
                        <textarea name="tep0_ocekivani_trosak" class="form-control form-control-sm" rows="2">{{ old('tep0_ocekivani_trosak', $tender->tep0_ocekivani_trosak ?? '') }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Planirani pokazatelji po TEP-u (profit/rizik/ukupno)</label>
                        <textarea name="tep0_planirani_pokazatelji" class="form-control form-control-sm" rows="2">{{ old('tep0_planirani_pokazatelji', $tender->tep0_planirani_pokazatelji ?? '') }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Definisani opšti trošak gradilišta (% od ugovorene vrednosti)</label>
                        <textarea name="tep0_opsti_trosak_gradilista" class="form-control form-control-sm" rows="2">{{ old('tep0_opsti_trosak_gradilista', $tender->tep0_opsti_trosak_gradilista ?? '') }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Marža % (dodaje se na cene u obradi / izlaznoj ponudi)</label>
                        <input type="number" name="tep0_marza_percent" class="form-control form-control-sm"
                               min="0" max="1000" step="1" inputmode="numeric"
                               value="{{ old('tep0_marza_percent', $tender->tep0_marza_percent !== null && $tender->tep0_marza_percent !== '' ? (int) round((float) $tender->tep0_marza_percent) : '') }}">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="submit" class="btn btn-warning btn-outline-dark btn-sm">
                            <i class="bi bi-save"></i> Sačuvaj TEP 0
                        </button>
                    </div>
                </div>
            </form>
            @else
            <dl class="row small mb-0">
                <dt class="col-sm-4">Osnovni parametri (ponuda)</dt>
                <dd class="col-sm-8">{{ $tender->tep0_osnovni_parametri ?: '—' }}</dd>
                <dt class="col-sm-4">Očekivani prihod po TEP-u (EUR)</dt>
                <dd class="col-sm-8">{{ $tender->tep0_ocekivani_prihod ?: '—' }}</dd>
                <dt class="col-sm-4">Očekivani trošak (EUR)</dt>
                <dd class="col-sm-8">{{ $tender->tep0_ocekivani_trosak ?: '—' }}</dd>
                <dt class="col-sm-4">Planirani pokazatelji</dt>
                <dd class="col-sm-8">{{ $tender->tep0_planirani_pokazatelji ?: '—' }}</dd>
                <dt class="col-sm-4">Opšti trošak gradilišta (%)</dt>
                <dd class="col-sm-8">{{ $tender->tep0_opsti_trosak_gradilista ?: '—' }}</dd>
                <dt class="col-sm-4">Marža %</dt>
                <dd class="col-sm-8">{{ $tender->tep0_marza_percent !== null && $tender->tep0_marza_percent !== '' ? (int) round((float) $tender->tep0_marza_percent).' %' : '—' }}</dd>
            </dl>
            @endif
            @include('tenders.partials.tep0-audit', ['tender' => $tender])
        </div>
    </div>
</div>
@endif
