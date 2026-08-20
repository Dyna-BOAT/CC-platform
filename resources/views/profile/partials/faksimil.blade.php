@php
    $canFaksimil = \App\Support\UserRoleAccess::canUseDocumentFaksimil($user);
@endphp
@if($canFaksimil)
<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Faksimil / potpis za dokumente</h2>
        <p class="text-muted small mb-0">
            Sačuvajte sliku svog potpisa na nalogu. Kasnije se stavlja na <strong>početak i kraj</strong>
            PDF ili Excel dokumenta pri obradi ponuda.
        </p>
    </div>

    @if(session('status') === 'faksimil-updated')
        <p class="text-success small">Faksimil je sačuvan na nalogu.</p>
    @endif
    @if(session('status') === 'faksimil-deleted')
        <p class="text-success small">Faksimil je uklonjen sa naloga.</p>
    @endif

    @if($user->hasFaksimil())
        <div class="mb-3">
            <div class="border rounded p-3 bg-light d-inline-block">
                <img src="{{ $user->faksimilUrl() }}"
                     alt="Faksimil"
                     style="max-height: 90px; max-width: 280px; object-fit: contain;">
            </div>
            <div class="form-text">Trenutno sačuvan faksimil.</div>
        </div>
    @else
        <div class="alert alert-warning py-2 small">
            Još nemate sačuvan faksimil. Prvo ga otpremite ovde, pa ga možete staviti na dokumente ponuda.
        </div>
    @endif

    <form method="POST" action="{{ route('profile.faksimil.update') }}" enctype="multipart/form-data" class="mb-2">
        @csrf
        @method('put')
        <div class="mb-2">
            <label for="faksimil" class="form-label">Slika potpisa (PNG, JPG, WEBP)</label>
            <input type="file" id="faksimil" name="faksimil" class="form-control" accept="image/png,image/jpeg,image/webp" required>
            @error('faksimil')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
            <div class="form-text">Preporuka: prozirna PNG pozadina, najviše 2 MB.</div>
        </div>
        <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">
            {{ $user->hasFaksimil() ? 'Zameni faksimil' : 'Sačuvaj faksimil' }}
        </button>
    </form>

    @if($user->hasFaksimil())
        <form method="POST" action="{{ route('profile.faksimil.destroy') }}"
              onsubmit="return confirm('Ukloniti sačuvani faksimil sa naloga?');">
            @csrf
            @method('delete')
            <button type="submit" class="btn btn-sm btn-outline-danger">Ukloni faksimil</button>
        </form>
    @endif
</section>
@endif
