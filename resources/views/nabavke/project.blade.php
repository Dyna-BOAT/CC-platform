@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h2>Plan nabavke materijala</h2>
    <div class="mb-3">
        <a href="{{ route('plan-nabavka.template.download', $projectId) }}" class="btn btn-sm btn-outline-secondary">
            Preuzmi šablon za import (Excel)
        </a>

        <form action="{{ route('plan-nabavka.import', $projectId) }}" method="POST" enctype="multipart/form-data" class="d-inline-block ms-2">
            @csrf
            <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control form-control-sm d-inline-block" style="width:280px;">
            <button class="btn btn-sm btn-warning btn-outline-dark">Uvezi</button>
        </form>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap gap-3 align-items-end">
            <div style="min-width:260px;">
                <label class="form-label mb-1"><strong>Verzija plana nabavke</strong></label>
                <select class="form-select form-select-sm" id="verzijaSelectPlan">
                    @foreach(($versions ?? []) as $v)
                        <option value="{{ $v }}" {{ (int)$v === (int)($verzija ?? 1) ? 'selected' : '' }}>
                            Verzija {{ $v }} {{ (int)$v === (int)($latestVersion ?? $v) ? '(Poslednja)' : '' }}
                        </option>
                    @endforeach
                </select>
                @if(!empty($versionInfo) && ($versionInfo->import_date || $versionInfo->import_file_name))
                    <div class="small text-muted mt-1">
                        @if($versionInfo->import_date) {{ $versionInfo->import_date->format('d.m.Y H:i') }} @endif
                        @if($versionInfo->import_file_name) — {{ \Illuminate\Support\Str::limit($versionInfo->import_file_name, 50) }} @endif
                    </div>
                @endif
            </div>
            <div class="ms-auto">
                @if(!empty($isDraft))
                    <span class="badge bg-warning text-dark">DRAFT</span>
                    <form method="POST" action="{{ route('plan-nabavka.confirmVersion', ['project' => $projectId, 'verzija' => $verzija]) }}" class="d-inline-block ms-2"
                        onsubmit="return confirm('Da li ste sigurni da želite da potvrdite verziju {{ $verzija }}? Nakon potvrde, verzija se ne može menjati.');">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-success">Potvrdi verziju</button>
                    </form>
                @else
                    <span class="badge bg-success">POTVRĐENO</span>
                @endif
            </div>
        </div>
    </div>
</div>
<div class="" style="background-color:#f8f9fa">
    <ul class="nav nav-tabs mb-3" id="planTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-osnovno" data-bs-toggle="tab" data-bs-target="#osnovno" type="button" role="tab" aria-controls="osnovno" aria-selected="true">Osnovni podaci</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-placanja" data-bs-toggle="tab" data-bs-target="#placanja" type="button" role="tab" aria-controls="placanja" aria-selected="false">Plaćanja</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-porudzbenice" data-bs-toggle="tab" data-bs-target="#porudzbenice" type="button" role="tab" aria-controls="porudzbenice" aria-selected="false">Porudžbenice</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-ponude" data-bs-toggle="tab" data-bs-target="#ponude" type="button" role="tab" aria-controls="ponude" aria-selected="false">Ponude</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-naplata" data-bs-toggle="tab" data-bs-target="#naplata" type="button" role="tab" aria-controls="naplata" aria-selected="false">Naplata</button>
        </li>
    </ul>

    <div class="tab-content">
        <form method="GET" action="{{ route('plan-nabavka.project.show', $projectId) }}" class="mb-3">
            <div class="row g-2">
                <input type="hidden" name="verzija" value="{{ $verzija ?? request('verzija') }}">
                <div class="col-auto">
                    <input type="text" name="grupa" value="{{ request('grupa') }}" class="form-control form-control-sm" placeholder="Grupa radova">
                </div>
                <div class="col-auto">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Svi statusi</option>
                        <option value="Planirano" {{ request('status')=='Planirano' ? 'selected' : '' }}>Planirano</option>
                        <option value="Podizvodjac ugovoreno" {{ request('status')=='podizvodjac ugovoreno' ? 'selected' : '' }}>Podizvođač - Ugovoreno</option>
                        <!-- dodaj ostale statuse koje koristiš -->
                    </select>
                </div>
                <div class="col-auto">
                    <label class="form-label small mb-0">Datum isporuke od:</label>
                    <input type="date" name="datum_isporuke_od" value="{{ request('datum_isporuke_od') }}" class="form-control form-control-sm">
                </div>
                <div class="col-auto">
                    <label class="form-label small mb-0">Datum isporuke do:</label>
                    <input type="date" name="datum_isporuke_do" value="{{ request('datum_isporuke_do') }}" class="form-control form-control-sm">
                </div>
                <div class="col-auto">
                    <button class="btn btn-sm btn-primary">Filtriraj</button>
                    <a href="{{ route('plan-nabavka.project.show', ['project' => $projectId, 'verzija' => ($verzija ?? request('verzija'))]) }}" class="btn btn-sm btn-secondary">Očisti filtere</a>
                </div>
            </div>
        </form>
        <div class="tab-pane fade show active" id="osnovno" role="tabpanel" aria-labelledby="tab-osnovno">
            <form method="POST" action="{{ route('plan_nabavkas.update', $projectId) }}">
                @csrf
                <input type="hidden" name="verzija" value="{{ $verzija }}">
                @method('PUT')
                @php
                $partners = \App\Models\PoslovniPartner::whereIn('tip', ['dobavljac','podizvodjac'])->orderBy('naziv')->get();
                @endphp
                <div class="table w-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            @if(!empty($isDraft))
                                <button type="button" id="toggleNewPlanRow" class="btn btn-sm btn-outline-primary">Dodaj novu stavku</button>
                            @endif
                        </div>
                        <div class="text-muted small">Unesite nove stavke u poslednjem redu nakon što kliknete "Dodaj novu stavku"</div>
                    </div>
                    <div class="table-scroll-wrapper w-100">
                        <table class="table table-bordered table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Grupa radova</th>
                                    <th>Pozicija</th>
                                    <th>Jedinica mere</th>
                                    <th>Količina</th>
                                    <th>Datum isporuke</th>
                                    <th>Datum ugovaranja</th>
                                    <th>Status</th>
                                    <th>Napomena</th>
                                    <th>Dobavljač-Izvođač</th>
                                    <th>Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($plans as $plan)
                                <tr>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][grupa_radova]" value="{{ $plan->grupa_radova }}" class="form-control" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][pozicija]" value="{{ $plan->pozicija ?? '' }}" class="form-control" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][jedinica_mere]" value="{{ $plan->jedinica_mere }}" class="form-control" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <input type="text" inputmode="decimal" name="plans[{{ $plan->id }}][proverene_kolicine]" value="{{ $plan->proverene_kolicine ?? $plan->kolicina ? number_format($plan->proverene_kolicine ?? $plan->kolicina, 2, ',', '.') : '' }}" class="form-control localized-number" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <input type="date" name="plans[{{ $plan->id }}][datum_isporuke]" value="{{ $plan->datum_isporuke }}" class="form-control" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <input type="date" name="plans[{{ $plan->id }}][datum_ugovaranja]" value="{{ $plan->datum_ugovaranja }}" class="form-control" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <select name="plans[{{ $plan->id }}][status]" class="form-control" {{ empty($isDraft) ? 'disabled' : '' }}>
                                            @foreach(['Poruceno','Planirano','Isporuceno','Otkazano', 'podizvodjac'] as $status)
                                            <option value="{{ $status }}" {{ $plan->status == $status ? 'selected' : '' }}>{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="plans[{{ $plan->id }}][napomena]" value="{{ $plan->napomena ?? $plan->opis_materijala }}" class="form-control" {{ empty($isDraft) ? 'readonly' : '' }}>
                                    </td>
                                    <td>
                                        <select name="plans[{{ $plan->id }}][poslovni_partner_id]" class="form-control poslovni-partner-select" {{ empty($isDraft) ? 'disabled' : '' }}>
                                            <option value="">-- Odaberi --</option>
                                            @foreach($partners as $partner)
                                            <option value="{{ $partner->id }}" {{ $plan->poslovni_partner_id == $partner->id ? 'selected' : '' }}>{{ $partner->naziv ?? $partner->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <!-- <form action="{{ route('plan-nabavka.approve', $plan->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-success" type="submit">Odobri</button>
                                        </form> -->
                                        <button class="btn btn-sm btn-info me-1" type="button" onclick="openInvoiceModal({{ $plan->id }});">Dodaj račun</button>

                                        @if(!empty($isDraft))
                                            <button class="btn btn-sm btn-primary btn-izmeni" data-id="{{ $plan->id }}" data-url="{{ route('plan-nabavka.item.update', $plan->id) }}">Izmeni</button>
                                        @endif

                                        <form action="{{ route('plan-nabavka.approve', $plan->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-success" type="submit">Odobri</button>
                                        </form>

                                        @if(auth()->user() && auth()->user()->hasRole('admin', 'Koordinator projekta'))
                                        <form action="{{ route('plan-nabavka.destroy', $plan->id) }}" method="POST" class="d-inline ms-1" onsubmit="return confirm('Da li ste sigurni da želite obrisati ovu stavku?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-danger" type="submit">Obriši</button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                                <tr class="table-success {{ empty($isDraft) ? 'd-none' : '' }}" id="newPlanRow">
                                    <td><input type="text" name="new[grupa_radova]" class="form-control"></td>
                                    <td><input type="text" name="new[pozicija_predmera]" class="form-control"></td>
                                    <td><input type="text" name="new[jedinica_mere]" class="form-control"></td>
                                    <td><input type="text" inputmode="decimal" name="new[proverene_kolicine]" class="form-control localized-number"></td>
                                    <td><input type="date" name="new[datum_isporuke]" class="form-control"></td>
                                    <td><input type="date" name="new[datum_ugovaranja]" class="form-control"></td>
                                    <td>
                                        <select name="new[status]" class="form-control">
                                            <option value="">--</option>
                                            @foreach(['Poruceno','Planirano','Isporuceno','Otkazano'] as $status)
                                            <option value="{{ $status }}">{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="text" name="new[napomena]" class="form-control"></td>
                                    <td>
                                        <select name="new[poslovni_partner_id]" class="form-control poslovni-partner-select">
                                            <option value="">-- Odaberi --</option>
                                            @foreach($partners as $partner)
                                            <option value="{{ $partner->id }}">{{ $partner->naziv ?? $partner->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <!-- Invoice modal -->
                        <div class="modal fade" id="invoiceModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <form id="invoiceForm" method="POST" enctype="multipart/form-data" class="modal-content">
                            @csrf
                            <input type="hidden" name="plan_nabavka_id" id="invoice_plan_id" value="">
                            <div class="modal-header">
                                <h5 class="modal-title">Dodaj račun za stavku</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-2">
                                <label class="form-label small">Iznos</label>
                                <input type="text" name="vrednost" class="form-control" id="invoice_vrednost">
                                </div>
                                <div class="mb-2">
                                <label class="form-label small">Datum</label>
                                <input type="date" name="datum_izdavanja" class="form-control">
                                </div>
                                <div class="mb-2">
                                <label class="form-label small">Fajl (PDF)</label>
                                <input type="file" name="file" accept=".pdf,.jpg,.png,.jpeg" class="form-control">
                                </div>
                                <div class="mb-2">
                                <label class="form-label small">Napomena</label>
                                <textarea name="napomena" class="form-control" rows="2"></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                                <button type="submit" class="btn btn-primary">Sačuvaj račun</button>
                            </div>
                            </form>
                        </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-warning btn-outline-dark mt-3">Sačuvaj izmene</button>
            </form>

            <div class="mt-3">
                {{ $plans->links('pagination.custom') }}
            </div>

        </div>

        <div class="tab-pane fade" id="placanja" role="tabpanel" aria-labelledby="tab-placanja">
            <h5>Plaćanja</h5>
            <p>Ovdje će biti prikaz i upravljanje plaćanjima vezanim za stavke.</p>
            <!-- TODO: implement payments UI -->
        </div>

        <div class="tab-pane fade" id="porudzbenice" role="tabpanel" aria-labelledby="tab-porudzbenice">
            <h5>Porudžbenice</h5>
            <p>Ovdje će biti porudžbenice / narudžbe za stavke.</p>
            <!-- TODO: implement purchase order UI -->
        </div>

        <div class="tab-pane fade" id="ponude" role="tabpanel" aria-labelledby="tab-ponude">
            <h5>Ponude</h5>
            <p>Ovdje će biti ponude (offeri) povezane sa stavkama.</p>
            <!-- TODO: implement offers UI -->
        </div>

        <div class="tab-pane fade" id="naplata" role="tabpanel" aria-labelledby="tab-naplata">
            <h5>Naplata</h5>
            <p>Ovdje će biti naplata / evidencija plaćanja i preostalih dugovanja.</p>
            <!-- TODO: implement collection UI -->
        </div>

    </div>

</div>
<style>
    td {
        min-width: 150px;
    }

    .table-scroll-wrapper {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        overflow-y: auto;
        max-height: calc(100vh - 220px);
        position: relative;
    }

    /* tabela NE sme da širi stranu */
    .table {
        width: max-content;
        min-width: 100%;
        table-layout: fixed;
    }

    /* zaglavlje */
    .table thead th {
        position: sticky;
        top: 0;
        background: #f8f9fa;
        z-index: 5;
    }

    /* osnovna širina kolona */
    .table th,
    .table td {
        min-width: 150px;
        white-space: nowrap;
    }

    /* 1️⃣ POZICIJA – fiksna */
    .table th:nth-child(1),
    .table td:nth-child(1) {
        position: sticky;
        left: 0;
        z-index: 6;
        background: #fff;
    }

    /* 2️⃣ NAZIV MATERIJALA – fiksna */
    .table th:nth-child(2),
    .table td:nth-child(2) {
        position: sticky;
        left: 150px;
        /* mora = širina prve kolone */
        z-index: 6;
        background: #fff;
    }

    /* header preko body */
    .table thead th:nth-child(1),
    .table thead th:nth-child(2) {
        z-index: 7;
    }

    .table-wrapper {
        max-height: calc(100vh - 220px);
        /* da ostane u ekranu */
        overflow: auto;
        border: 1px solid #dee2e6;
        background: #fff;
    }

    /* da header ostane vidljiv */
    .table thead th {
        position: sticky;
        top: 0;
        background: #f8f9fa;
        z-index: 2;
    }

    /* kolone ne budu zbijene */
    td,
    th {
        min-width: 150px;
        white-space: nowrap;
        padding: 0 !important;
    }

    .table th:first-child,
    .table td:first-child {
        position: sticky;
        left: 0;
        background: #fff;
        z-index: 3;
    }

    .table thead th:first-child {
        z-index: 4;
    }
    .select2-selection__clear[type="button"],
    .select2-selection__rendered span {
    display: inline-block;
    vertical-align: middle;
    box-shadow: 1px 1px 2px rgba(0,0,0,0.1);
    }
      .select2-selection__clear[type="button"] {
        color: #888;
        font-weight: 400;
        cursor: pointer;
        border: none;
        background: transparent;}
</style>
<script>
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest && e.target.closest('.btn-izmeni');
    if (!btn) return;

    const url = btn.getAttribute('data-url');
    if (!url) return alert('Nije podešen endpoint za izmenu.');

    const row = btn.closest('tr');
    const inputs = row.querySelectorAll('input[name], select[name], textarea[name]');
    const payload = {};

    inputs.forEach(i => {
        const name = i.name || '';
        // extract last bracketed key from names like plans[123][field]
        const m = name.match(/\[([^\]]+)\](?!.*\[)/);
        const field = m ? m[1] : name;

        let val = (i.type === 'checkbox') ? (i.checked ? 1 : 0) : i.value;

        // normalize localized-number values
        if (i.classList && i.classList.contains('localized-number') && typeof val === 'string') {
            val = val.replace(/\u00A0/g, '').replace(/\s/g, '');
            val = val.replace(/\./g, '').replace(/,/g, '.');
        }

        payload[field] = val;
    });

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    btn.disabled = true;
    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify(payload)
        });

        const data = await res.json().catch(() => null);

            if (!res.ok) {
                // show validation errors if present
                if (data && data.errors) {
                    const first = Object.values(data.errors)[0];
                    alert(Array.isArray(first) ? first[0] : first);
                } else if (data && data.message) {
                    alert(data.message);
                } else {
                    alert('Greška pri čuvanju');
                }
            } else {
                alert('Sačuvano.');
                // optional: update row inputs from returned data.plan
            }
        } catch (err) {
            console.error(err);
            alert('Greška pri konekciji.');
        } finally {
            btn.disabled = false;
        }
    });
  
  document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = '{{ csrf_token() }}';
    const projectId = '{{ $projectId }}';
    const invoiceModalEl = document.getElementById('invoiceModal');
    let invoiceModal;
    if (invoiceModalEl) invoiceModal = new bootstrap.Modal(invoiceModalEl);

    window.openInvoiceModal = function(planId) {
        document.getElementById('invoice_plan_id').value = planId;
        if (invoiceModal) invoiceModal.show();
    };

    // handle invoice submit
    const invoiceForm = document.getElementById('invoiceForm');
    if (invoiceForm) {
        invoiceForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const fd = new FormData(invoiceForm);
            // include project id in URL
            fetch("{{ url('/situacija-izlazna') }}/" + projectId, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                body: fd
            }).then(r => {
                if (!r.ok) throw new Error('Greška pri dodavanju računa');
                return r.json().catch(()=>null);
            }).then(() => {
                if (invoiceModal) invoiceModal.hide();
                alert('Račun dodat.');
            }).catch(err => {
                console.error(err);
                alert('Greška pri dodavanju računa.');
            });
        });
    }

    // update single plan via existing bulk update endpoint (send only one plan)
    window.updateSinglePlan = function(planId) {
        // gather inputs for this row
        const selectors = {
            grupa: `input[name="plans[${planId}][grupa_radova]"]`,
            pozicija: `input[name="plans[${planId}][pozicija]"]`,
            jedinica: `input[name="plans[${planId}][jedinica_mere]"]`,
            kolicina: `input[name="plans[${planId}][proverene_kolicine]"]`,
            datum_isporuke: `input[name="plans[${planId}][datum_isporuke]"]`,
            datum_ugovaranja: `input[name="plans[${planId}][datum_ugovaranja]"]`,
            status: `select[name="plans[${planId}][status]"]`,
            napomena: `input[name="plans[${planId}][napomena]"]`,
            partner: `select[name="plans[${planId}][poslovni_partner_id]"]`
        };
        const data = new URLSearchParams();
        data.append('_method', 'PUT');
        data.append('_token', csrfToken);
        // package single plan under plans[ID][...]
        Object.keys(selectors).forEach(key => {
            const el = document.querySelector(selectors[key]);
            if (!el) return;
            data.append(`plans[${planId}][${key === 'kolicina' ? 'proverene_kolicine' : key}]`, el.value);
        });

        fetch("{{ route('plan_nabavkas.update', $projectId) }}", {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: data
        }).then(resp => {
            if (!resp.ok) throw new Error('Network response was not ok');
            return resp.json().catch(()=>null);
        }).then(json => {
            alert('Stavka je ažurirana.');
            // optionally reload row or page:
            // location.reload();
        }).catch(err => {
            console.error(err);
            alert('Greška pri ažuriranju stavke.');
        });
    };
});
    document.addEventListener('DOMContentLoaded', function() {
        // initialize select2 for poslovni partner selects (searchable dropdown)
        if (window.jQuery && typeof jQuery().select2 === 'function') {
            $('.poslovni-partner-select').select2({
                width: 'resolve',
                placeholder: '-- Odaberi --',
                allowClear: true,
                theme: 'bootstrap-5'
            });
        }
        // Localized number formatting for količine
        function parseLocalizedToPlain(val) {
            if (val === null || val === undefined) return '';
            val = String(val).trim();
            if (val === '') return '';
            val = val.replace(/\u00A0/g, '').replace(/\s/g, '');
            val = val.replace(/\./g, '').replace(/,/g, '.');
            val = val.replace(/[^0-9\.\-]/g, '');
            return val;
        }

        function formatPlainToLocalized(val) {
            if (val === null || val === undefined || val === '') return '';
            let n = Number(parseLocalizedToPlain(val));
            if (isNaN(n)) return val;
            return n.toLocaleString('de-DE', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        document.querySelectorAll('.localized-number').forEach(function(el) {
            if (el.value && el.value !== '') el.value = formatPlainToLocalized(el.value);
            el.addEventListener('focus', function() {
                el.value = parseLocalizedToPlain(el.value);
            });
            el.addEventListener('blur', function() {
                el.value = formatPlainToLocalized(el.value);
            });
        });

        // Normalize before submit
        document.querySelectorAll('form').forEach(function(form) {
            form.addEventListener('submit', function() {
                form.querySelectorAll('.localized-number').forEach(function(i) {
                    i.value = parseLocalizedToPlain(i.value);
                });
            });
        });

        // Toggle new plan row visibility
        const toggleBtn = document.getElementById('toggleNewPlanRow');
        const newRow = document.getElementById('newPlanRow');
        if (toggleBtn && newRow) {
            toggleBtn.addEventListener('click', function() {
                newRow.classList.toggle('d-none');
                toggleBtn.textContent = newRow.classList.contains('d-none') ? 'Dodaj novu stavku' : 'Sakrij novi red';
                if (!newRow.classList.contains('d-none')) {
                    // focus first input in new row
                    const first = newRow.querySelector('input, select, textarea');
                    if (first) first.focus();
                }
            });
        }
    });
</script>
@endsection

@push('scripts')
<script>
    document.getElementById('verzijaSelectPlan')?.addEventListener('change', function() {
        const params = new URLSearchParams(window.location.search);
        params.set('verzija', this.value);
        window.location.href = @json(route('plan-nabavka.project.show', $projectId)) + '?' + params.toString();
    });
</script>
@endpush