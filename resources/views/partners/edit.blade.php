@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h1>Izmeni poslovnog partnera</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('partners.update', $partner) }}">
        @csrf
        @method('PUT')

        @include('partners.partials._form_fields', ['partner' => $partner])

        <hr class="my-4">
        <div class="d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Kontakt osobe</h6>
            <button type="button"
                    class="btn btn-sm btn-outline-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#kontaktEditModal"
                    data-mode="create">
                + Dodaj kontakt osobu
            </button>
        </div>

        <div class="table-responsive mt-2">
            <table class="table table-sm table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Ime i prezime</th>
                        <th>Email</th>
                        <th>Telefon</th>
                        <th>Pozicija</th>
                        <th style="width:120px;">Akcije</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($partner->kontakti as $k)
                        <tr>
                            <td>
                                {{ $k->punoIme() }}
                                @if(!empty($k->inactive))
                                    <span class="badge text-bg-secondary ms-1">nije aktivan</span>
                                @endif
                            </td>
                            <td>{{ $k->email }}</td>
                            <td>{{ $k->telefon }}</td>
                            <td>{{ $k->pozicija }}</td>
                            <td>
                                <button type="button"
                                        class="btn btn-sm btn-warning js-edit-kontakt"
                                        data-bs-toggle="modal"
                                        data-bs-target="#kontaktEditModal"
                                        data-id="{{ $k->id }}"
                                        data-ime="{{ $k->punoIme() }}"
                                        data-email="{{ $k->email }}"
                                        data-telefon="{{ $k->telefon }}"
                                        data-pozicija="{{ $k->pozicija }}"
                                        data-inactive="{{ (int)($k->inactive ?? 0) }}">
                                    Izmeni
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted">Nema dodatih kontakata.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partners.partials._kategorije_radova', ['partner' => $partner])

        <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
            <button type="submit" class="btn btn-primary">Ažuriraj</button>
            <a href="{{ route('poslovni-partner.panel', $partner) }}" class="btn btn-outline-secondary">Kartica</a>
        </div>
    </form>

    <form method="POST" action="{{ route('partners.destroy', $partner) }}" class="mt-4"
          onsubmit="return confirm('Obrisati partnera „{{ $partner->naziv }}”? Kontakti i ocene idu sa njim. Ako je vezan za ugovore/planove, brisanje neće proći.');">
        @csrf
        <button type="submit" class="btn btn-outline-danger btn-sm">Obriši partnera</button>
    </form>
</div>

<!-- Modal: Add/Edit kontakt osoba -->
<div class="modal fade" id="kontaktEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="kontaktEditForm" action="{{ route('partner.kontakt.store', $partner->id) }}">
                @csrf
                <input type="hidden" name="_method" id="kontaktMethod" value="POST">

                <div class="modal-header">
                    <h5 class="modal-title" id="kontaktEditTitle">Dodaj kontakt osobu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Ime i prezime</label>
                        <input type="text" name="ime" id="kontaktIme" class="form-control" required placeholder="npr. Petar Petrović">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="kontaktEmail" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Telefon</label>
                        <input type="text" name="telefon" id="kontaktTelefon" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Pozicija</label>
                        <input type="text" name="pozicija" id="kontaktPozicija" class="form-control">
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" value="1" id="kontaktInactive" name="inactive">
                        <label class="form-check-label" for="kontaktInactive">Nije aktivan</label>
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
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('kontaktEditModal');
    const form = document.getElementById('kontaktEditForm');
    const methodEl = document.getElementById('kontaktMethod');
    const titleEl = document.getElementById('kontaktEditTitle');
    const imeEl = document.getElementById('kontaktIme');
    const emailEl = document.getElementById('kontaktEmail');
    const telEl = document.getElementById('kontaktTelefon');
    const pozEl = document.getElementById('kontaktPozicija');
    const inactiveEl = document.getElementById('kontaktInactive');

    const storeUrl = @json(route('partner.kontakt.store', $partner->id));
    const updateUrlTpl = @json(url('partner/' . $partner->id . '/kontakt/__ID__'));

    modalEl?.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        const isEdit = btn && btn.classList.contains('js-edit-kontakt');

        if (!btn || !form) return;

        if (!isEdit) {
            titleEl.textContent = 'Dodaj kontakt osobu';
            form.action = storeUrl;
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
        form.action = updateUrlTpl.replace('__ID__', id);
        methodEl.value = 'PUT';

        imeEl.value = btn.getAttribute('data-ime') || '';
        emailEl.value = btn.getAttribute('data-email') || '';
        telEl.value = btn.getAttribute('data-telefon') || '';
        pozEl.value = btn.getAttribute('data-pozicija') || '';
        if (inactiveEl) inactiveEl.checked = (btn.getAttribute('data-inactive') || '0') === '1';
    });
});
</script>
@endpush
