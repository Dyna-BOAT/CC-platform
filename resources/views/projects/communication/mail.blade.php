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

                    <div class="col-12 col-lg-3">
                        <label class="form-label fw-semibold">Status</label>
                        <select class="form-select" name="status">
                            <option value="poslato" @selected(old('status', 'poslato') === 'poslato')>Poslato</option>
                            <option value="u_toku" @selected(old('status') === 'u_toku')>U toku</option>
                            <option value="potvrdjeno" @selected(old('status') === 'potvrdjeno')>Potvrđeno</option>
                        </select>
                    </div>

                    <div class="col-12 col-lg-3">
                        <label class="form-label fw-semibold">Podsetnik (datum)</label>
                        <input type="date" class="form-control" name="reminder_at" value="{{ old('reminder_at') }}">
                        <div class="small text-muted mt-1">Opciono: poslaće podsetnik ako nije rešeno.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Tekst poruke</label>
                        <textarea name="body" class="form-control" rows="6" required>{{ old('body') }}</textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Prilozi</label>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="btnOpenDrivePick" data-bs-toggle="modal" data-bs-target="#drivePickModal">
                                Dodaj sa Drive
                            </button>
                            <span class="small text-muted" id="driveSourceHint">Izabrani Drive fajlovi će se dodati kao linkovi u poruku i u evidenciju.</span>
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
                                        <th>Status</th>
                                        <th>Podsetnik</th>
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
                                            <td style="min-width:140px;">
                                                @php
                                                    $statusVal = $row->status ?? 'poslato';
                                                @endphp
                                                <select class="form-select form-select-sm js-comm-status"
                                                        data-list="{{ $t['key'] }}"
                                                        data-id="{{ $row->id }}"
                                                        data-prev="{{ $statusVal }}">
                                                    <option value="poslato" @selected($statusVal === 'poslato')>Poslato</option>
                                                    <option value="u_toku" @selected($statusVal === 'u_toku')>U toku</option>
                                                    <option value="potvrdjeno" @selected($statusVal === 'potvrdjeno')>Potvrđeno</option>
                                                </select>
                                            </td>
                                            <td style="min-width:160px;">
                                                @php
                                                    $remVal = optional($row->reminder_at)->format('Y-m-d');
                                                @endphp
                                                <input type="date"
                                                       class="form-control form-control-sm js-comm-reminder"
                                                       data-list="{{ $t['key'] }}"
                                                       data-id="{{ $row->id }}"
                                                       data-prev="{{ $remVal }}"
                                                       value="{{ $remVal }}">
                                                @if(!empty($row->reminder_sent_at))
                                                    <div class="small text-muted mt-1">Poslato: {{ optional($row->reminder_sent_at)->format('d.m.Y') }}</div>
                                                @endif
                                            </td>
                                            <td>{{ $row->subject }}</td>
                                            <td style="min-width:260px; max-width:420px;">
                                                <div class="small" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit(strip_tags($row->body), 600) }}</div>
                                            </td>
                                            <td style="min-width:180px;">
                                                @if(($row->attachments ?? collect())->count() > 0)
                                                    <ul class="mb-0 ps-3 small">
                                                        @foreach($row->attachments as $a)
                                                            <li>
                                                                @php
                                                                    $docType = $a->doc_type ?? null;
                                                                    $docBadge = match ($docType) {
                                                                        'odgovor' => ['label' => 'Odgovor', 'class' => 'text-bg-success'],
                                                                        'izvestaj' => ['label' => 'Izveštaj', 'class' => 'text-bg-info'],
                                                                        default => ['label' => 'Pitanje', 'class' => 'text-bg-secondary'],
                                                                    };
                                                                @endphp
                                                                <span class="badge {{ $docBadge['class'] }} me-1">{{ $docBadge['label'] }}</span>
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

                                                <div class="mt-2">
                                                    <button type="button"
                                                            class="btn btn-outline-secondary btn-sm js-open-typed-attach"
                                                            data-list="{{ $t['key'] }}"
                                                            data-id="{{ $row->id }}"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#typedAttachModal">
                                                        Dodaj prilog
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="text-muted">Nema poruka.</td>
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
                <h5 class="modal-title">Dodaj dokument sa Drive</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-8">
                        <label class="form-label small mb-1">Base folder</label>
                        <select class="form-select form-select-sm" id="driveBase">
                            @foreach(($driveBases ?? ['4.0 Izvođenje']) as $b)
                                <option value="{{ $b }}">{{ $b }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <button class="btn btn-outline-primary btn-sm w-100" type="button" id="btnDriveLoad">Učitaj</button>
                    </div>
                </div>

                <hr>
                <div class="row g-3">
                    <div class="col-12 col-md-5">
                        <div class="small text-muted mb-2">Podfolderi</div>
                        <div id="driveFolders" class="border rounded p-2" style="max-height: 260px; overflow:auto;">
                            <div class="text-muted small">Učitaj bazni folder da vidiš podfoldere.</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-7">
                        <div class="small text-muted mb-2" id="driveCurrentPath">Dokumenta iz selektovanog foldera</div>
                        <div id="driveFiles" class="border rounded p-2" style="max-height: 260px; overflow:auto;">
                            <div class="text-muted small">Selektuj folder da vidiš fajlove.</div>
                        </div>
                    </div>
                </div>
                <div class="small text-muted mt-2">Izabrani fajlovi će se dodati u poruku kao linkovi.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

<!-- Typed attachment modal (Odgovor / Izvestaj) -->
<div class="modal fade" id="typedAttachModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('projects.communication.mail.attachment', $project) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="list" id="typedAttachList">
                <input type="hidden" name="id" id="typedAttachMsgId">

                <div class="modal-header">
                    <h5 class="modal-title">Dodaj prilog (odgovor / izveštaj)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Tip dokumenta</label>
                        <select class="form-select" name="doc_type" required>
                            <option value="odgovor">Odgovor</option>
                            <option value="izvestaj">Izveštaj</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Fajl</label>
                        <input type="file" class="form-control" name="file" required>
                        <div class="small text-muted mt-1">Fajl se čuva na Drive i link se dodaje u priloge.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
                </div>
            </form>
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
    const btnOpenDrivePick = document.getElementById('btnOpenDrivePick');
    const driveFolders = document.getElementById('driveFolders');
    const driveFiles = document.getElementById('driveFiles');
    const baseEl = document.getElementById('driveBase');
    const driveCurrentPath = document.getElementById('driveCurrentPath');
    const driveSourceHint = document.getElementById('driveSourceHint');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const rootLists = ['rfi', 'rfc', 'ms', 'mts', 'trm'];
    let selectedDriveSubfolder = '';
    let loadedBaseFolders = [];

    function checkedLists() {
        return Array.from(document.querySelectorAll('input[name^="log_"]:checked'))
            .map(el => (el.name || '').replace(/^log_/, ''));
    }

    function preferredDriveBase() {
        const selected = checkedLists();
        const hasBase = (name) => loadedBaseFolders.some(v => (v || '').startsWith(name));

        if (selected.includes('td')) {
            if (hasBase('3.0 Projektovanje')) return '3.0 Projektovanje';
            return '3.0 Projektovanje';
        }
        if (selected.some(key => rootLists.includes(key))) {
            if (hasBase('4.0 Izvođenje')) return '4.0 Izvođenje';
            if (hasBase('4.0 Izvodjenje')) return '4.0 Izvodjenje';
            return '4.0 Izvođenje';
        }
        return loadedBaseFolders[0] || '4.0 Izvođenje';
    }

    function updateDriveContextUi() {
        const selected = checkedLists();
        const wantsTd = selected.includes('td');
        const wantsExecution = selected.some(key => rootLists.includes(key));

        Array.from(baseEl?.options || []).forEach(opt => {
            const val = (opt.value || '').trim();
            const isProj = val.startsWith('3.0 Projektovanje');
            const isExec = val.startsWith('4.0 Izvo');
            opt.hidden = false;

            if (wantsTd && !wantsExecution) {
                opt.hidden = !isProj;
            } else if (wantsExecution && !wantsTd) {
                opt.hidden = !isExec;
            }
        });

        if (baseEl) {
            const pref = preferredDriveBase();
            const exists = Array.from(baseEl.options).some(o => o.value === pref && !o.hidden);
            if (exists) baseEl.value = pref;
        }

        if (driveSourceHint) {
            if (wantsTd && !wantsExecution) {
                driveSourceHint.textContent = 'Za TD su dostupni podfolderi i dokumenta iz foldera 3.0 Projektovanje.';
            } else if (wantsExecution) {
                driveSourceHint.textContent = 'Za RFI/RFC/MS/MTS/TRM su dostupni podfolderi i dokumenta iz foldera 4.0 Izvođenje.';
            } else {
                driveSourceHint.textContent = 'Izabrani Drive fajlovi će se dodati kao linkovi u poruku i u evidenciju.';
            }
        }
    }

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

    async function loadDrivePath(base, sub = '') {
        const cleanBase = (base || '').trim();
        const cleanSub = (sub || '').trim().replace(/^\/+|\/+$/g, '');
        const path = cleanSub ? `${cleanBase}/${cleanSub}` : cleanBase;

        const url = `{{ url('/projects/' . $project->id . '/komunikacija/drive-list') }}?path=${encodeURIComponent(path)}`;
        const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }});
        const data = await res.json();
        if (!res.ok) {
            throw new Error(data?.message || 'Greška pri učitavanju sa Drive-a.');
        }
        return {
            dirs: data.dirs || [],
            files: data.files || [],
            path,
        };
    }

    async function loadBaseFoldersFromProjectRoot() {
        if (!baseEl) return;
        try {
            const data = await loadDrivePath('', '');
            const dirs = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            const filtered = dirs.filter(name =>
                name.startsWith('3.0 Projektovanje') ||
                name.startsWith('4.0 Izvođenje') ||
                name.startsWith('4.0 Izvodjenje')
            );
            loadedBaseFolders = filtered.length ? filtered : dirs;

            if (loadedBaseFolders.length === 0) return;

            baseEl.innerHTML = loadedBaseFolders.map(name => {
                const safe = name.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                return `<option value="${safe}">${safe}</option>`;
            }).join('');
        } catch (e) {
            // fallback to server-rendered options
        }
    }

    function renderDriveFolders(base, dirs) {
        selectedDriveSubfolder = '';
        if (driveCurrentPath) {
            driveCurrentPath.textContent = 'Dokumenta iz selektovanog foldera';
        }
        driveFiles.innerHTML = '<div class="text-muted small">Selektuj folder da vidiš fajlove.</div>';

        if (!dirs || dirs.length === 0) {
            driveFolders.innerHTML = '<div class="text-muted small">Nema podfoldera u izabranom baznom folderu.</div>';
            return;
        }

        driveFolders.innerHTML = dirs.map(d => {
            const safeName = (d.name || '').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            return `
                <label class="d-flex gap-2 align-items-start mb-2 small">
                    <input type="radio" class="form-check-input mt-1 js-drive-folder-choice" name="drive_folder_choice" value="${safeName}">
                    <span>📁 ${safeName}</span>
                </label>
            `;
        }).join('');

        driveFolders.querySelectorAll('.js-drive-folder-choice').forEach(el => {
            el.addEventListener('change', async function(){
                if (!this.checked) return;
                selectedDriveSubfolder = this.value || '';
                if (driveCurrentPath) {
                    driveCurrentPath.textContent = `Dokumenta: ${base}/${selectedDriveSubfolder}`;
                }
                driveFiles.innerHTML = '<div class="text-muted small">Učitavam fajlove...</div>';
                try {
                    const data = await loadDrivePath(base, selectedDriveSubfolder);
                    renderDriveFiles(base, selectedDriveSubfolder, data.files || []);
                } catch (e) {
                    driveFiles.innerHTML = '<div class="text-danger small">Greška pri učitavanju fajlova.</div>';
                }
            });
        });
    }

    async function loadSelectedBaseFolders() {
        const base = (baseEl?.value || '').trim();
        if (!base) return;
        selectedDriveSubfolder = '';
        if (driveFolders) {
            driveFolders.innerHTML = '<div class="text-muted small">Učitavam podfoldere...</div>';
        }
        driveFiles.innerHTML = '<div class="text-muted small">Učitavam...</div>';
        try {
            const data = await loadDrivePath(base, '');
            const dirs = data.dirs || [];
            const files = data.files || [];
            renderDriveFolders(base, dirs);

            // If there are no subfolders, show files from the selected base directly.
            if (dirs.length === 0) {
                renderDriveFiles(base, '', files);
            } else {
                driveFiles.innerHTML = '<div class="text-muted small">Selektuj folder da vidiš fajlove.</div>';
            }
        } catch (e) {
            if (driveFolders) {
                driveFolders.innerHTML = `<div class="text-danger small">${(e && e.message) ? e.message : 'Greška pri učitavanju podfoldera.'}</div>`;
            }
            driveFiles.innerHTML = '<div class="text-muted small">Selektuj folder da vidiš fajlove.</div>';
        }
    }

    function renderDriveFiles(base, sub, files) {
        const currentPath = sub ? `${base}/${sub}` : base;
        if (driveCurrentPath) {
            driveCurrentPath.textContent = `Dokumenta: ${currentPath}`;
        }

        const fileHtml = (files || []).map(f => {
            const safeName = (f.name || '').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            return `
                <label class="d-flex gap-2 align-items-start mb-1 small">
                    <input type="checkbox" data-drive-id="${f.id}">
                    <span>📄 ${safeName}</span>
                </label>
            `;
        }).join('');

        if (!fileHtml) {
            driveFiles.innerHTML = '<div class="text-muted small">Nema fajlova u selektovanom folderu.</div>';
            return;
        }

        driveFiles.innerHTML = fileHtml;

        driveFiles.querySelectorAll('input[type="checkbox"][data-drive-id]').forEach(cb => {
            cb.addEventListener('change', syncHiddenDriveIds);
        });
    }

    if (btnLoad) {
        btnLoad.addEventListener('click', loadSelectedBaseFolders);
    }

    baseEl?.addEventListener('change', function() {
        loadSelectedBaseFolders();
    });

    document.querySelectorAll('input[name^="log_"]').forEach(el => {
        el.addEventListener('change', updateDriveContextUi);
    });
    btnOpenDrivePick?.addEventListener('click', function(){
        updateDriveContextUi();
        selectedDriveSubfolder = '';
        if (driveCurrentPath) driveCurrentPath.textContent = 'Dokumenta iz selektovanog foldera';
        if (driveFolders) {
            driveFolders.innerHTML = '<div class="text-muted small">Učitaj bazni folder da vidiš podfoldere.</div>';
        }
        driveFiles.innerHTML = '<div class="text-muted small">Selektuj folder da vidiš fajlove.</div>';
        loadSelectedBaseFolders();
    });
    loadBaseFoldersFromProjectRoot().finally(() => {
        updateDriveContextUi();
    });

    // Status change (Poslato / U toku / Potvrdjeno)
    document.querySelectorAll('.js-comm-status').forEach(sel => {
        sel.addEventListener('change', async function(){
            const list = this.dataset.list || '';
            const id = this.dataset.id || '';
            const prev = this.dataset.prev || 'poslato';
            const status = this.value || 'poslato';

            try {
                const res = await fetch(`{{ url('/projects/' . $project->id . '/komunikacija/status') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ list, id, status }),
                });

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.value = prev;
                    return;
                }

                this.dataset.prev = data.status || status;
            } catch (e) {
                this.value = prev;
            }
        });
    });

    // Reminder date change
    document.querySelectorAll('.js-comm-reminder').forEach(inp => {
        inp.addEventListener('change', async function(){
            const list = this.dataset.list || '';
            const id = this.dataset.id || '';
            const prev = this.dataset.prev || '';
            const reminder_at = this.value || '';

            try {
                const res = await fetch(`{{ url('/projects/' . $project->id . '/komunikacija/reminder') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ list, id, reminder_at }),
                });

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.value = prev;
                    return;
                }

                this.dataset.prev = data.reminder_at || '';
                this.value = data.reminder_at || '';
            } catch (e) {
                this.value = prev;
            }
        });
    });

    // Typed attachment modal values
    const typedListEl = document.getElementById('typedAttachList');
    const typedIdEl = document.getElementById('typedAttachMsgId');
    document.querySelectorAll('.js-open-typed-attach').forEach(btn => {
        btn.addEventListener('click', function(){
            if (typedListEl) typedListEl.value = this.dataset.list || '';
            if (typedIdEl) typedIdEl.value = this.dataset.id || '';
        });
    });
});
</script>
@endpush

