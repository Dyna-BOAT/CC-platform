@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $canManageContacts = $canManageContacts ?? false;
    $canAddContacts = $canAddContacts ?? $canManageContacts;
    $firstPartner = $partners->first();
@endphp
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-1">Imenik kontakata podizvođača</h5>
            <p class="text-muted small mb-0">{{ $project->name ?? '' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-people me-1"></i> Matrica komunikacije
            </a>
        </div>
    </div>

    @if($canAddContacts)
    <div class="card mb-4" id="imenik-dodaj">
        <div class="card-header bg-light">
            <strong>Dodaj firmu na imenik</strong>
        </div>
        <div class="card-body">
            <ul class="nav nav-tabs mb-3" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" id="tab-pretraga" data-bs-toggle="tab" data-bs-target="#pane-pretraga" type="button">Pretraga firme</button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" id="tab-nova" data-bs-toggle="tab" data-bs-target="#pane-nova" type="button">Nova firma</button>
                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="pane-pretraga">
                    <form method="POST" action="{{ route('projects.podizvodjac-kontakti.attach', $project) }}" id="imenik-postojeca-form">
                        @csrf
                        <input type="hidden" name="mode" value="postojeca">
                        <input type="hidden" name="partner_id" id="imenik-partner-id" value="">
                        <label class="form-label small text-muted" for="imenik-firma-q">Firma (naziv, PIB ili OIB)</label>
                        <div class="input-group input-group-sm mb-2" style="max-width: 420px;">
                            <input type="search" class="form-control" id="imenik-firma-q" placeholder="Ukucajte bar 2 slova" autocomplete="off">
                            <button class="btn btn-outline-secondary" type="button" id="imenik-firma-trazi">Traži</button>
                        </div>
                        <div id="imenik-firma-rezultat" class="list-group mb-3" style="max-width: 520px;"></div>
                        <div id="imenik-kontakti-box" class="d-none">
                            <div class="fw-semibold mb-2" id="imenik-firma-naziv"></div>
                            <div id="imenik-kontakti-lista" class="mb-3"></div>
                            <div class="border rounded p-3 bg-light mb-3">
                                <div class="fw-semibold mb-2">Novi kontakt</div>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="form-label small" for="imenik-novo-ime">Ime i prezime</label>
                                        <input type="text" name="ime" id="imenik-novo-ime" class="form-control form-control-sm" placeholder="npr. Petar Petrović">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small" for="imenik-novo-email">Email</label>
                                        <input type="email" name="email" id="imenik-novo-email" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small" for="imenik-novo-tel">Telefon</label>
                                        <input type="text" name="telefon" id="imenik-novo-tel" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small" for="imenik-novo-poz">Pozicija</label>
                                        <input type="text" name="pozicija" id="imenik-novo-poz" class="form-control form-control-sm">
                                    </div>
                                </div>
                            </div>
                            <button class="btn btn-primary btn-sm" type="submit">Dodaj na imenik</button>
                        </div>
                    </form>
                </div>
                <div class="tab-pane fade" id="pane-nova">
                    <form method="POST" action="{{ route('projects.podizvodjac-kontakti.attach', $project) }}">
                        @csrf
                        <input type="hidden" name="mode" value="nova">
                        <div class="row g-2 mb-3">
                            <div class="col-md-5">
                                <label class="form-label small" for="imenik-nova-naziv">Naziv firme</label>
                                <input type="text" name="naziv" id="imenik-nova-naziv" class="form-control form-control-sm" required maxlength="255">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small" for="imenik-nova-pib">{{ \App\Models\PoslovniPartner::poreznaOznaka($project->drzava ?? null) }}</label>
                                <input type="text" name="pib" id="imenik-nova-pib" class="form-control form-control-sm" required maxlength="255">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="imenik-nova-email">Email firme</label>
                                <input type="email" name="email_firme" id="imenik-nova-email" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="border rounded p-3 bg-light mb-3">
                            <div class="fw-semibold mb-2">Novi kontakt</div>
                            <p class="small text-muted mb-2">Može ostati prazno. Firma i dalje ulazi u imenik projekta.</p>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small">Ime i prezime</label>
                                    <input type="text" name="ime" class="form-control form-control-sm" placeholder="npr. Petar Petrović">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Email</label>
                                    <input type="email" name="email" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Telefon</label>
                                    <input type="text" name="telefon" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Pozicija</label>
                                    <input type="text" name="pozicija" class="form-control form-control-sm">
                                </div>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm" type="submit">Sačuvaj firmu</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @endif

    <div class="card mb-4">
        <div class="card-header bg-light">
            <strong>Kontakti firmi na planu podugovaranja i firme dodate na imenik</strong>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label small text-muted mb-1" for="js-podizvodjac-filter">Pretraga (firma, ime, e-mail, telefon, pozicija)</label>
                <input type="search"
                       class="form-control form-control-sm"
                       id="js-podizvodjac-filter"
                       placeholder="Filtriraj imenik…"
                       autocomplete="off">
            </div>

            <div class="table-responsive">
                <table class="table align-middle" id="js-podizvodjac-table">
                    <thead>
                        <tr>
                            <th>Firma</th>
                            <th>Kontakt</th>
                            <th>Pozicija</th>
                            <th>Email</th>
                            <th>Telefon</th>
                            @if($canAddContacts)
                                <th class="text-end" style="width:160px;">Akcije</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($partners as $partner)
                            @php
                                $kontakti = $partner->kontakti;
                                $rows = $kontakti->isNotEmpty() ? $kontakti : collect([null]);
                            @endphp
                            @foreach($rows as $kontakt)
                                @php
                                    $search = mb_strtolower(trim(implode(' ', array_filter([
                                        $partner->naziv,
                                        $partner->email,
                                        $kontakt?->punoIme(),
                                        $kontakt?->email,
                                        $kontakt?->telefon,
                                        $kontakt?->pozicija,
                                    ]))));
                                @endphp
                                <tr data-search="{{ $search }}">
                                    <td>
                                        @if($loop->first)
                                            <strong>{{ $partner->naziv }}</strong>
                                            @if($partner->imenik_rucno)
                                                <span class="badge text-bg-light border ms-1">na imeniku</span>
                                            @endif
                                            @if($partner->email)
                                                <div class="small text-muted">{{ $partner->email }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td>
                                        @if($kontakt)
                                            {{ $kontakt->punoIme() }}
                                            @if($kontakt->inactive)
                                                <span class="badge text-bg-secondary ms-1">nije aktivan</span>
                                            @endif
                                        @else
                                            <span class="text-muted">Nema unetih kontakata</span>
                                        @endif
                                    </td>
                                    <td>{{ $kontakt?->pozicija ?: '—' }}</td>
                                    <td>
                                        @if($kontakt?->email)
                                            <a href="mailto:{{ $kontakt->email }}">{{ $kontakt->email }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if($kontakt?->telefon)
                                            <a href="tel:{{ $kontakt->telefon }}">{{ $kontakt->telefon }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    @if($canAddContacts)
                                        <td class="text-end">
                                            <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                                @if($loop->first)
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-primary js-add-kontakt"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#imenikKontaktModal"
                                                            data-partner-id="{{ $partner->id }}">
                                                        Dodaj
                                                    </button>
                                                @endif
                                                @if($kontakt && $canManageContacts)
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary js-edit-kontakt"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#imenikKontaktModal"
                                                            data-partner-id="{{ $partner->id }}"
                                                            data-id="{{ $kontakt->id }}"
                                                            data-ime="{{ $kontakt->punoIme() }}"
                                                            data-email="{{ $kontakt->email }}"
                                                            data-telefon="{{ $kontakt->telefon }}"
                                                            data-pozicija="{{ $kontakt->pozicija }}"
                                                            data-inactive="{{ (int) ($kontakt->inactive ?? 0) }}">
                                                        Izmeni
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="{{ $canAddContacts ? 6 : 5 }}" class="text-center text-muted py-4">
                                    Nema firmi na planu podugovaranja ni na imeniku ovog projekta.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if($canAddContacts && $partners->isNotEmpty())
<div class="modal fade" id="imenikKontaktModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="imenikKontaktForm" action="{{ route('projects.podizvodjac-kontakti.store', [$project, $firstPartner]) }}">
                @csrf
                <input type="hidden" name="_method" id="imenikKontaktMethod" value="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="imenikKontaktTitle">Dodaj kontakt osobu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label" for="imenikPartnerId">Firma</label>
                        <select id="imenikPartnerId" class="form-select" required>
                            @foreach($partners as $partner)
                                <option value="{{ $partner->id }}">{{ $partner->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="imenikKontaktIme">Ime i prezime</label>
                        <input type="text" name="ime" id="imenikKontaktIme" class="form-control" required placeholder="npr. Petar Petrović">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="imenikKontaktEmail">Email</label>
                        <input type="email" name="email" id="imenikKontaktEmail" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="imenikKontaktTelefon">Telefon</label>
                        <input type="text" name="telefon" id="imenikKontaktTelefon" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="imenikKontaktPozicija">Pozicija</label>
                        <input type="text" name="pozicija" id="imenikKontaktPozicija" class="form-control">
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" value="1" id="imenikKontaktInactive" name="inactive">
                        <label class="form-check-label" for="imenikKontaktInactive">Nije aktivan</label>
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
@endif

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const firmaQ = document.getElementById('imenik-firma-q');
    const firmaBtn = document.getElementById('imenik-firma-trazi');
    const firmaList = document.getElementById('imenik-firma-rezultat');
    const kontaktiBox = document.getElementById('imenik-kontakti-box');
    const kontaktiLista = document.getElementById('imenik-kontakti-lista');
    const firmaNaziv = document.getElementById('imenik-firma-naziv');
    const partnerIdEl = document.getElementById('imenik-partner-id');
    const postojecaForm = document.getElementById('imenik-postojeca-form');
    const firmeUrl = @json(route('projects.podizvodjac-kontakti.firme', $project));

    function esc(value) {
        return String(value || '').replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function showFirma(firma) {
        if (!partnerIdEl || !kontaktiBox || !kontaktiLista || !firmaNaziv) return;
        partnerIdEl.value = String(firma.id);
        firmaNaziv.textContent = firma.naziv + (firma.pib ? ' · ' + window.partnerPoreznaOznaka(firma) + ' ' + firma.pib : '');
        const contacts = Array.isArray(firma.kontakti) ? firma.kontakti : [];
        if (contacts.length === 0) {
            kontaktiLista.innerHTML = '<p class="text-muted small mb-0">Ova firma nema kontakte. Upišite novi ispod.</p>';
        } else {
            kontaktiLista.innerHTML = '<div class="small text-muted mb-1">Izaberite postojeće kontakte</div>' + contacts.map(function (k) {
                const meta = [k.pozicija, k.email, k.telefon].filter(Boolean).join(' · ');
                return '<div class="form-check">'
                    + '<input class="form-check-input" type="checkbox" name="kontakt_ids[]" value="' + esc(k.id) + '" id="imenik-k-' + esc(k.id) + '">'
                    + '<label class="form-check-label" for="imenik-k-' + esc(k.id) + '">' + esc(k.ime)
                    + (k.inactive ? ' <span class="text-muted">(nije aktivan)</span>' : '')
                    + (meta ? '<div class="small text-muted">' + esc(meta) + '</div>' : '')
                    + '</label></div>';
            }).join('');
        }
        kontaktiBox.classList.remove('d-none');
    }

    async function traziFirme() {
        if (!firmaQ || !firmaList) return;
        const q = (firmaQ.value || '').trim();
        firmaList.innerHTML = '';
        if (q.length < 2) {
            firmaList.innerHTML = '<div class="text-muted small">Ukucajte bar 2 slova.</div>';
            return;
        }
        const response = await fetch(firmeUrl + '?q=' + encodeURIComponent(q), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!response.ok) {
            firmaList.innerHTML = '<div class="text-danger small">Pretraga nije uspela.</div>';
            return;
        }
        const data = await response.json();
        const firme = Array.isArray(data.firme) ? data.firme : [];
        if (firme.length === 0) {
            firmaList.innerHTML = '<div class="text-muted small">Nema firme. Otvorite tab Nova firma.</div>';
            return;
        }
        firme.forEach(function (firma) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action';
            const mesto = [firma.mesto, firma.drzava].filter(Boolean).join(', ');
            btn.textContent = firma.naziv
                + (firma.pib ? ' · ' + firma.pib : '')
                + (mesto ? ' · ' + mesto : '');
            btn.addEventListener('click', function () { showFirma(firma); });
            firmaList.appendChild(btn);
        });
    }

    firmaBtn?.addEventListener('click', traziFirme);
    firmaQ?.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            traziFirme();
        }
    });
    postojecaForm?.addEventListener('submit', function (event) {
        if (!partnerIdEl || partnerIdEl.value === '') {
            event.preventDefault();
            firmaList.innerHTML = '<div class="text-danger small">Prvo izaberite firmu iz pretrage.</div>';
        }
    });

    const input = document.getElementById('js-podizvodjac-filter');
    const table = document.getElementById('js-podizvodjac-table');
    if (input && table) {
        input.addEventListener('input', function () {
            const q = (input.value || '').trim().toLowerCase();
            table.querySelectorAll('tbody tr[data-search]').forEach(function (tr) {
                const hay = tr.getAttribute('data-search') || '';
                tr.hidden = q !== '' && !hay.includes(q);
            });
        });
    }

    const modalEl = document.getElementById('imenikKontaktModal');
    const form = document.getElementById('imenikKontaktForm');
    if (!modalEl || !form) return;

    const methodEl = document.getElementById('imenikKontaktMethod');
    const titleEl = document.getElementById('imenikKontaktTitle');
    const partnerEl = document.getElementById('imenikPartnerId');
    const imeEl = document.getElementById('imenikKontaktIme');
    const emailEl = document.getElementById('imenikKontaktEmail');
    const telEl = document.getElementById('imenikKontaktTelefon');
    const pozEl = document.getElementById('imenikKontaktPozicija');
    const inactiveEl = document.getElementById('imenikKontaktInactive');
    const storeTpl = @json(url('projects/'.$project->id.'/imenik-podizvodjaca/__PARTNER__/kontakt'));
    const updateTpl = @json(url('projects/'.$project->id.'/imenik-podizvodjaca/__PARTNER__/kontakt/__ID__'));

    modalEl.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (!btn) return;

        const partnerId = btn.getAttribute('data-partner-id') || (partnerEl?.options[0]?.value || '');
        const isEdit = btn.classList.contains('js-edit-kontakt');
        if (partnerEl) {
            partnerEl.value = partnerId;
            partnerEl.disabled = isEdit;
        }

        if (!isEdit) {
            titleEl.textContent = 'Dodaj kontakt osobu';
            form.action = storeTpl.replace('__PARTNER__', partnerId);
            methodEl.value = 'POST';
            imeEl.value = '';
            emailEl.value = '';
            telEl.value = '';
            pozEl.value = '';
            if (inactiveEl) inactiveEl.checked = false;
            return;
        }

        const id = btn.getAttribute('data-id') || '';
        titleEl.textContent = 'Izmeni kontakt osobu';
        form.action = updateTpl.replace('__PARTNER__', partnerId).replace('__ID__', id);
        methodEl.value = 'PUT';
        imeEl.value = btn.getAttribute('data-ime') || '';
        emailEl.value = btn.getAttribute('data-email') || '';
        telEl.value = btn.getAttribute('data-telefon') || '';
        pozEl.value = btn.getAttribute('data-pozicija') || '';
        if (inactiveEl) inactiveEl.checked = (btn.getAttribute('data-inactive') || '0') === '1';
    });

    partnerEl?.addEventListener('change', function () {
        if (methodEl.value !== 'POST') return;
        form.action = storeTpl.replace('__PARTNER__', partnerEl.value);
    });
});
</script>
@endpush
@endsection
