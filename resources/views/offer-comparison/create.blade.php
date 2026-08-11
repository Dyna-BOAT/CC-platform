@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold mb-1">Novo poređenje ponuda</h2>
            <p class="text-muted small mb-0">Predmer + Excel ponude (isti format). Match: šifra / rb.</p>
        </div>
        <a href="{{ route('offer-comparison.index', array_filter(['tender_id' => $tenderId, 'project_id' => $projectId])) }}"
           class="btn btn-outline-secondary btn-sm">← Lista</a>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('offer-comparison.store') }}" enctype="multipart/form-data" id="oc-form">
        @csrf
        <input type="hidden" name="tender_id" value="{{ $tenderId }}">
        <input type="hidden" name="project_id" value="{{ $projectId ?? $project?->id }}">

        <div class="card mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Naslov</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title') }}"
                           placeholder="npr. Zemljani radovi — 3 ponude">
                </div>

                <h6 class="fw-semibold">Predmer (Excel)</h6>
                <div class="row g-2 mb-2">
                    <div class="col-md-8">
                        <label class="form-label small">Drive link ili file ID</label>
                        <input type="text" name="predmer_drive_url" class="form-control"
                               value="{{ old('predmer_drive_url') }}"
                               placeholder="https://drive.google.com/file/d/.../view">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">ili upload</label>
                        <input type="file" name="predmer_file" class="form-control" accept=".xlsx,.xls,.xlsm,.csv">
                    </div>
                </div>
                <div class="small text-muted">Za Drive preuzimanje potreban je projekat sa Google nalogom.</div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Ponude</strong>
                <button type="button" class="btn btn-sm btn-outline-primary" id="oc-add-bid">+ Dodaj ponudu</button>
            </div>
            <div class="card-body" id="oc-bids">
                @for($i = 0; $i < max(2, count(old('bids', [1,2]))); $i++)
                    <div class="border rounded p-3 mb-2 oc-bid-row">
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label small">Oznaka</label>
                                <input type="text" name="bids[{{ $i }}][label]" class="form-control form-control-sm"
                                       value="{{ old("bids.$i.label", 'Ponuda '.chr(65+$i)) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Partner (opciono)</label>
                                <select name="bids[{{ $i }}][poslovni_partner_id]" class="form-select form-select-sm">
                                    <option value="">—</option>
                                    @foreach($partners as $p)
                                        <option value="{{ $p->id }}" @selected((string)old("bids.$i.poslovni_partner_id") === (string)$p->id)>
                                            {{ $p->naziv }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Excel upload</label>
                                <input type="file" name="bids[{{ $i }}][file]" class="form-control form-control-sm" accept=".xlsx,.xls,.xlsm,.csv">
                            </div>
                            <div class="col-12">
                                <label class="form-label small">Drive link</label>
                                <input type="text" name="bids[{{ $i }}][drive_url]" class="form-control form-control-sm"
                                       value="{{ old("bids.$i.drive_url") }}"
                                       placeholder="https://drive.google.com/file/d/...">
                            </div>
                        </div>
                    </div>
                @endfor
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end">
            <button type="submit" class="btn btn-primary">Uporedi sada</button>
        </div>
    </form>
</div>

<template id="oc-bid-template">
    <div class="border rounded p-3 mb-2 oc-bid-row">
        <div class="row g-2">
            <div class="col-md-4">
                <label class="form-label small">Oznaka</label>
                <input type="text" name="bids[__I__][label]" class="form-control form-control-sm" value="Ponuda">
            </div>
            <div class="col-md-4">
                <label class="form-label small">Partner (opciono)</label>
                <select name="bids[__I__][poslovni_partner_id]" class="form-select form-select-sm">
                    <option value="">—</option>
                    @foreach($partners as $p)
                        <option value="{{ $p->id }}">{{ $p->naziv }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Excel upload</label>
                <input type="file" name="bids[__I__][file]" class="form-control form-control-sm" accept=".xlsx,.xls,.xlsm,.csv">
            </div>
            <div class="col-12">
                <label class="form-label small">Drive link</label>
                <input type="text" name="bids[__I__][drive_url]" class="form-control form-control-sm" placeholder="https://drive.google.com/file/d/...">
            </div>
        </div>
    </div>
</template>

<script>
(function () {
    const wrap = document.getElementById('oc-bids');
    const tpl = document.getElementById('oc-bid-template');
    const btn = document.getElementById('oc-add-bid');
    if (!wrap || !tpl || !btn) return;
    btn.addEventListener('click', function () {
        const i = wrap.querySelectorAll('.oc-bid-row').length;
        if (i >= 10) return;
        const html = tpl.innerHTML.replaceAll('__I__', String(i));
        wrap.insertAdjacentHTML('beforeend', html);
        const last = wrap.querySelector('.oc-bid-row:last-child input[name*="[label]"]');
        if (last) last.value = 'Ponuda ' + String.fromCharCode(65 + i);
    });
})();
</script>
@endsection
