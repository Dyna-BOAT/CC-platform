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
            @if($canAddContacts && $partners->isNotEmpty())
                <button type="button"
                        class="btn btn-primary btn-sm js-add-kontakt"
                        data-bs-toggle="modal"
                        data-bs-target="#imenikKontaktModal"
                        data-partner-id="{{ $firstPartner?->id }}">
                    <i class="bi bi-plus-lg me-1"></i> Dodaj kontakt
                </button>
            @endif
            <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-people me-1"></i> Matrica komunikacije
            </a>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-light">
            <strong>Kontakti firmi ugovorenih ili dodeljenih na planu podugovaranja</strong>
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
                                    Nema podizvođača sa plana podugovaranja ili ugovora za ovaj projekat.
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
