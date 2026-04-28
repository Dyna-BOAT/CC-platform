@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">✉️ Komunikacija — {{ $project->name }}</h3>
            <div class="text-muted small">
                Slanje e-mailova osobama iz matrice komunikacije + evidencija (RFI/RFC/MS/MTS/TRM).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">💬 Matrica</a>
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Nazad</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header bg-light">
            <strong>Nova poruka</strong>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('projects.communication.mail.send', $project) }}" enctype="multipart/form-data">
                @csrf

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold">Primaoci (iz matrice komunikacije)</label>
                        <div class="border rounded p-2" style="max-height: 240px; overflow:auto;">
                            <div class="row g-2">
                                @foreach(($matrixPeople ?? []) as $p)
                                    <div class="col-12 col-md-6">
                                        <div class="d-flex gap-2 align-items-start">
                                            <div class="d-flex flex-column gap-1">
                                                <label class="form-check mb-0 small">
                                                    <input class="form-check-input js-to" type="checkbox" name="to_recipients[]" value="{{ $p->id }}">
                                                    <span class="form-check-label">To</span>
                                                </label>
                                                <label class="form-check mb-0 small">
                                                    <input class="form-check-input js-cc" type="checkbox" name="cc_recipients[]" value="{{ $p->id }}">
                                                    <span class="form-check-label">CC</span>
                                                </label>
                                            </div>
                                            <div>
                                                <div class="fw-semibold">
                                                    {{ $p->name ?? '—' }}
                                                    @if($p->inactive)
                                                        <span class="badge text-bg-secondary ms-1">nije više na projektu</span>
                                                    @endif
                                                </div>
                                                <div class="small text-muted">{{ $p->position ?? '—' }} • {{ $p->email ?? 'bez email-a' }}</div>
                                                <div class="small text-muted">{{ $p->company_name ?? '' }} • {{ $p->contributor_role ?? '' }}</div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="small text-muted mt-1">Napomena: ako osoba nema email, neće dobiti poruku.</div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Predmet</label>
                        <input type="text" class="form-control" name="subject" value="{{ old('subject', 'Komunikacija — ' . $project->name) }}" required>
                    </div>

                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Evidencija (lista)</label>
                        <div class="d-flex flex-wrap gap-3">
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_rfi" value="1" @checked(old('log_rfi'))>
                                <span class="form-check-label">RFI</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_rfc" value="1" @checked(old('log_rfc'))>
                                <span class="form-check-label">RFC</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_ms" value="1" @checked(old('log_ms'))>
                                <span class="form-check-label">MS</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_mts" value="1" @checked(old('log_mts'))>
                                <span class="form-check-label">MTS</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_trm" value="1" @checked(old('log_trm'))>
                                <span class="form-check-label">TRM</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_obavestenja" value="1" @checked(old('log_obavestenja'))>
                                <span class="form-check-label">Obaveštenja</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_dopisi" value="1" @checked(old('log_dopisi'))>
                                <span class="form-check-label">Dopisi</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_td" value="1" @checked(old('log_td'))>
                                <span class="form-check-label">TD</span>
                            </label>
                        </div>
                        <div class="small text-muted mt-1">Ako ništa ne čekiraš, poruka se upisuje u RFI.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Tekst poruke</label>
                        <textarea name="body" class="form-control" rows="6" required>{{ old('body') }}</textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Prilozi</label>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#drivePickModal">
                                Dodaj sa Drive (4.0 Izvođenje)
                            </button>
                            <span class="small text-muted">Izabrani Drive fajlovi će se dodati kao linkovi u poruku i u evidenciju.</span>
                        </div>
                        <input type="file" class="form-control" name="attachments[]" multiple>
                        <div class="small text-muted mt-1">
                            Maks 20MB po fajlu. Lokalni prilozi se čuvaju i na Google Drive u `2.0 Komunikacija/...` (po izabranoj listi).
                        </div>
                    </div>

                    <div class="col-12 text-end">
                        <button class="btn btn-primary">Pošalji</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @php
        $tabs = [
            ['key' => 'rfi', 'label' => 'RFI', 'rows' => $rfi ?? collect()],
            ['key' => 'rfc', 'label' => 'RFC', 'rows' => $rfc ?? collect()],
            ['key' => 'ms',  'label' => 'MS',  'rows' => $ms ?? collect()],
            ['key' => 'mts', 'label' => 'MTS', 'rows' => $mts ?? collect()],
            ['key' => 'trm', 'label' => 'TRM', 'rows' => $trm ?? collect()],
            ['key' => 'obavestenja', 'label' => 'Obaveštenja', 'rows' => $obavestenja ?? collect()],
            ['key' => 'dopisi', 'label' => 'Dopisi', 'rows' => $dopisi ?? collect()],
            ['key' => 'td', 'label' => 'TD', 'rows' => $td ?? collect()],
        ];
    @endphp

    <div class="card">
        <div class="card-header bg-light">
            <strong>Liste (poslato)</strong>
        </div>
        <div class="card-body">
            <ul class="nav nav-tabs" role="tablist">
                @foreach($tabs as $t)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if($loop->first) active @endif"
                                data-bs-toggle="tab"
                                data-bs-target="#tab-{{ $t['key'] }}"
                                type="button" role="tab">
                            {{ $t['label'] }} ({{ count($t['rows']) }})
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="tab-content pt-3">
                @foreach($tabs as $t)
                    <div class="tab-pane fade @if($loop->first) show active @endif" id="tab-{{ $t['key'] }}" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Datum</th>
                                        <th>Poslao</th>
                                        <th>Kome</th>
                                        <th>Pozicija</th>
                                        <th>Predmet</th>
                                        <th>Tekst</th>
                                        <th>Prilozi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($t['rows'] as $row)
                                        <tr>
                                            <td>{{ optional($row->created_at)->format('d.m.Y H:i') }}</td>
                                            <td>#{{ $row->sent_by }}</td>
                                            <td>{{ $row->to_name ?? '' }}<div class="small text-muted">{{ $row->to_email }}</div></td>
                                            <td>{{ $row->to_position ?? '—' }}</td>
                                            <td>{{ $row->subject }}</td>
                                            <td style="min-width:260px; max-width:420px;">
                                                <div class="small" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit(strip_tags($row->body), 600) }}</div>
                                            </td>
                                            <td style="min-width:180px;">
                                                @if(($row->attachments ?? collect())->count() > 0)
                                                    <ul class="mb-0 ps-3 small">
                                                        @foreach($row->attachments as $a)
                                                            <li>
                                                                @if($a->url)
                                                                    <a href="{{ $a->url }}" target="_blank">{{ $a->original_name }}</a>
                                                                @else
                                                                    {{ $a->original_name }}
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @else
                                                    <span class="text-muted small">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-muted">Nema poruka.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

<!-- Drive pick modal -->
<div class="modal fade" id="drivePickModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Dodaj dokument sa Drive (4.0 Izvođenje)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-5">
                        <label class="form-label small mb-1">Base folder</label>
                        <select class="form-select form-select-sm" id="driveBase">
                            @foreach(($driveBases ?? ['4.0 Izvođenje']) as $b)
                                <option value="{{ $b }}">{{ $b }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label small mb-1">Podfolder (relativno)</label>
                        <input class="form-control form-control-sm" id="driveSub" placeholder="npr. 4.06 Nabavka">
                    </div>
                    <div class="col-12 col-md-2">
                        <button class="btn btn-outline-primary btn-sm w-100" type="button" id="btnDriveLoad">Učitaj</button>
                    </div>
                </div>

                <hr>
                <div class="small text-muted mb-2">Fajlovi</div>
                <div id="driveFiles" class="border rounded p-2" style="max-height: 260px; overflow:auto;">
                    <div class="text-muted small">Učitaj folder da vidiš fajlove.</div>
                </div>
                <div class="small text-muted mt-2">Izabrani fajlovi će se dodati u poruku kao linkovi.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function(){
    // Prevent selecting same person as To and CC
    document.querySelectorAll('.js-to').forEach(el => {
        el.addEventListener('change', function(){
            if (!this.checked) return;
            const id = this.value;
            const cc = document.querySelector('.js-cc[value="' + id + '"]');
            if (cc) cc.checked = false;
        });
    });
    document.querySelectorAll('.js-cc').forEach(el => {
        el.addEventListener('change', function(){
            if (!this.checked) return;
            const id = this.value;
            const to = document.querySelector('.js-to[value="' + id + '"]');
            if (to) to.checked = false;
        });
    });

    const btnLoad = document.getElementById('btnDriveLoad');
    const driveFiles = document.getElementById('driveFiles');
    const baseEl = document.getElementById('driveBase');
    const subEl = document.getElementById('driveSub');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // hidden wrapper inside the form
    const form = document.querySelector('form[action="{{ route('projects.communication.mail.send', $project) }}"]');
    const hiddenWrapId = 'driveHiddenWrapper';
    let hiddenWrap = document.getElementById(hiddenWrapId);
    if (!hiddenWrap && form) {
        hiddenWrap = document.createElement('div');
        hiddenWrap.id = hiddenWrapId;
        form.appendChild(hiddenWrap);
    }

    function syncHiddenDriveIds() {
        if (!hiddenWrap) return;
        hiddenWrap.innerHTML = '';
        driveFiles.querySelectorAll('input[type="checkbox"][data-drive-id]').forEach(cb => {
            if (!cb.checked) return;
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'drive_doc_ids[]';
            inp.value = cb.dataset.driveId;
            hiddenWrap.appendChild(inp);
        });
    }

    if (btnLoad) {
        btnLoad.addEventListener('click', async function(){
            const base = (baseEl?.value || '').trim();
            const sub = (subEl?.value || '').trim().replace(/^\/+|\/+$/g, '');
            const path = sub ? (base + '/' + sub) : base;
            if (!path) return;
            driveFiles.innerHTML = '<div class="text-muted small">Učitavam...</div>';
            try {
                const url = `{{ url('/projects/' . $project->id . '/komunikacija/drive-list') }}?path=${encodeURIComponent(path)}`;
                const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }});
                const data = await res.json();
                const files = data.files || [];
                if (files.length === 0) {
                    driveFiles.innerHTML = '<div class="text-muted small">Nema fajlova u folderu.</div>';
                    return;
                }
                driveFiles.innerHTML = files.map(f => {
                    const safeName = (f.name || '').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    return `
                        <label class="d-flex gap-2 align-items-start mb-1 small">
                            <input type="checkbox" data-drive-id="${f.id}">
                            <span>${safeName}</span>
                        </label>
                    `;
                }).join('');
                driveFiles.querySelectorAll('input[type="checkbox"][data-drive-id]').forEach(cb => {
                    cb.addEventListener('change', syncHiddenDriveIds);
                });
            } catch (e) {
                driveFiles.innerHTML = '<div class="text-danger small">Greška pri učitavanju.</div>';
            }
        });
    }
});
</script>
@endpush

