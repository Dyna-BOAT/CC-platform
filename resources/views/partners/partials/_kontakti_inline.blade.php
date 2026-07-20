@php
    $oldKontakti = old('kontakti', [[]]);
    if (! is_array($oldKontakti) || $oldKontakti === []) {
        $oldKontakti = [[]];
    }
@endphp

<hr class="my-4">
<div class="d-flex align-items-center justify-content-between">
    <h6 class="mb-0">Kontakt osobe</h6>
    <button type="button" class="btn btn-sm btn-outline-primary" id="add-kontakt">+ Dodaj kontakt osobu</button>
</div>
<small class="text-muted d-block mt-1 mb-2">Nije obavezno — možete dodati jednu ili više kontakt osoba odmah pri unosu partnera.</small>

<div id="kontakti-container" class="mt-2">
    @foreach($oldKontakti as $index => $kontakt)
        <div class="kontakt-row mb-3 p-3 border rounded bg-light">
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label small">Ime i prezime</label>
                    <input type="text" class="form-control form-control-sm" name="kontakti[{{ $index }}][ime]" value="{{ $kontakt['ime'] ?? '' }}" placeholder="npr. Petar Petrović">
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Email</label>
                    <input type="email" class="form-control form-control-sm" name="kontakti[{{ $index }}][email]" value="{{ $kontakt['email'] ?? '' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Telefon</label>
                    <input type="text" class="form-control form-control-sm" name="kontakti[{{ $index }}][telefon]" value="{{ $kontakt['telefon'] ?? '' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Pozicija</label>
                    <input type="text" class="form-control form-control-sm" name="kontakti[{{ $index }}][pozicija]" value="{{ $kontakt['pozicija'] ?? '' }}">
                </div>
            </div>
            @if($index > 0)
                <button type="button" class="btn btn-sm btn-danger mt-2 remove-kontakt">Ukloni</button>
            @endif
        </div>
    @endforeach
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    let kontaktIndex = {{ count($oldKontakti) }};
    const container = document.getElementById('kontakti-container');
    const addBtn = document.getElementById('add-kontakt');
    if (!container || !addBtn) return;

    addBtn.addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'kontakt-row mb-3 p-3 border rounded bg-light';
        row.innerHTML = `
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label small">Ime i prezime</label>
                    <input type="text" class="form-control form-control-sm" name="kontakti[${kontaktIndex}][ime]" placeholder="npr. Petar Petrović">
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Email</label>
                    <input type="email" class="form-control form-control-sm" name="kontakti[${kontaktIndex}][email]">
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Telefon</label>
                    <input type="text" class="form-control form-control-sm" name="kontakti[${kontaktIndex}][telefon]">
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Pozicija</label>
                    <input type="text" class="form-control form-control-sm" name="kontakti[${kontaktIndex}][pozicija]">
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-danger mt-2 remove-kontakt">Ukloni</button>
        `;
        container.appendChild(row);
        kontaktIndex++;
    });

    container.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-kontakt');
        if (!btn) return;
        btn.closest('.kontakt-row')?.remove();
    });
});
</script>
@endpush
@endonce
