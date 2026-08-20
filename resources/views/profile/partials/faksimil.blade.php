@php
    $canFaksimil = \App\Support\UserRoleAccess::canUseDocumentFaksimil($user);
    $sigCfg = $canFaksimil ? $user->digitalSignatureConfig() : null;
@endphp
@if($canFaksimil)
<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Digitalni potpis / faksimil</h2>
        <p class="text-muted small mb-0">
            Sačuvajte potpis i pečat na nalogu. Na dokumentu: <strong>Potpiši → pozicioniraj → sačuvaj PDF ili Google Sheet</strong>.
        </p>
    </div>

    @if(session('status') === 'faksimil-updated')
        <p class="text-success small">Podešavanja digitalnog potpisa su sačuvana.</p>
    @endif
    @if(session('status') === 'faksimil-deleted')
        <p class="text-success small">Potpis je uklonjen sa naloga.</p>
    @endif
    @if(session('status') === 'pecat-deleted')
        <p class="text-success small">Pečat je uklonjen sa naloga.</p>
    @endif

    @if(! $user->hasFaksimil())
        <div class="alert alert-warning py-2 small">
            Još nemate sačuvan potpis. Otpremite ga ovde pre potpisivanja dokumenata ponuda.
        </div>
    @endif

    <form method="POST" action="{{ route('profile.faksimil.update') }}" enctype="multipart/form-data" class="mb-3">
        @csrf
        @method('put')

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label">Upload potpisa (PNG, JPG, WEBP)</label>
                @if($user->hasFaksimil())
                    <div class="border rounded p-2 bg-light mb-2 d-inline-block">
                        <img src="{{ $user->faksimilUrl() }}" alt="Potpis" style="max-height: 70px; max-width: 240px; object-fit: contain;">
                    </div>
                @endif
                <input type="file" name="faksimil" class="form-control" accept="image/png,image/jpeg,image/webp">
                @error('faksimil')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
                <div class="form-text">Preporuka: prozirna PNG pozadina, najviše 2 MB.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Upload pečata (PNG, JPG, WEBP)</label>
                @if($user->hasPecat())
                    <div class="border rounded p-2 bg-light mb-2 d-inline-block">
                        <img src="{{ $user->pecatUrl() }}" alt="Pečat" style="max-height: 70px; max-width: 160px; object-fit: contain;">
                    </div>
                @endif
                <input type="file" name="pecat" class="form-control" accept="image/png,image/jpeg,image/webp">
                @error('pecat')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label">Ime i prezime</label>
                <input type="text" class="form-control" value="{{ $user->name }}" readonly disabled>
            </div>
            <div class="col-md-6">
                <label for="signature_titula_digital" class="form-label">Funkcija / titula</label>
                <input type="text" id="signature_titula_digital" name="signature_titula" class="form-control"
                       placeholder="npr. Direktor"
                       value="{{ old('signature_titula', $user->signature_titula) }}">
            </div>
            <div class="col-md-6">
                <label for="signature_width" class="form-label">Veličina potpisa (px)</label>
                <input type="number" id="signature_width" name="signature_width" class="form-control"
                       min="80" max="420" step="10"
                       value="{{ old('signature_width', $sigCfg['width'] ?? 180) }}">
            </div>
            <div class="col-md-6">
                <label for="signature_default_position" class="form-label">Podrazumevana pozicija</label>
                <select id="signature_default_position" name="signature_default_position" class="form-select">
                    @php $pos = old('signature_default_position', $sigCfg['position'] ?? 'start_end'); @endphp
                    <option value="start_end" @selected($pos === 'start_end')>Početak i kraj dokumenta</option>
                    <option value="bottom_right" @selected($pos === 'bottom_right')>Dole desno</option>
                    <option value="bottom_left" @selected($pos === 'bottom_left')>Dole levo</option>
                    <option value="top_right" @selected($pos === 'top_right')>Gore desno</option>
                    <option value="top_left" @selected($pos === 'top_left')>Gore levo</option>
                </select>
            </div>
        </div>

        <div class="mb-3">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="signature_show_signed" value="1"
                       id="signature_show_signed" @checked(old('signature_show_signed', $sigCfg['showSigned'] ?? true))>
                <label class="form-check-label" for="signature_show_signed">Opcija „Potpisano”</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="signature_show_date" value="1"
                       id="signature_show_date" @checked(old('signature_show_date', $sigCfg['showDate'] ?? true))>
                <label class="form-check-label" for="signature_show_date">Datum</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="signature_show_name" value="1"
                       id="signature_show_name" @checked(old('signature_show_name', $sigCfg['showName'] ?? true))>
                <label class="form-check-label" for="signature_show_name">Ime i funkcija</label>
            </div>
        </div>

        <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj digitalni potpis</button>
    </form>

    <div class="d-flex flex-wrap gap-2">
        @if($user->hasFaksimil())
            <form method="POST" action="{{ route('profile.faksimil.destroy') }}"
                  onsubmit="return confirm('Ukloniti sačuvani potpis sa naloga?');">
                @csrf
                @method('delete')
                <button type="submit" class="btn btn-sm btn-outline-danger">Ukloni potpis</button>
            </form>
        @endif
        @if($user->hasPecat())
            <form method="POST" action="{{ route('profile.faksimil.pecat.destroy') }}"
                  onsubmit="return confirm('Ukloniti sačuvani pečat sa naloga?');">
                @csrf
                @method('delete')
                <button type="submit" class="btn btn-sm btn-outline-danger">Ukloni pečat</button>
            </form>
        @endif
    </div>
</section>
@endif
