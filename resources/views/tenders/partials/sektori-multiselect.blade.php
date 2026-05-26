@php
    use App\Models\Tender;
    use App\Support\TenderSektori;

    $selected = TenderSektori::sanitizeList($selectedSektori ?? []);
    $defaultForCreator = TenderSektori::defaultForCreator(auth()->user());
    if ($selected === [] && !empty($defaultForCreator)) {
        $selected = $defaultForCreator;
    }
    $mustPick = TenderSektori::creatorMustPickSektori(auth()->user());
    $inputId = $inputId ?? 'sektori_' . uniqid();
@endphp
<div class="col-12">
    <label class="form-label fw-semibold" for="{{ $inputId }}">
        Sektori tendera
        @if($mustPick && $selected === [])
            <span class="text-danger">*</span>
        @endif
    </label>
    <select name="sektori[]" id="{{ $inputId }}" class="form-select" multiple size="6" @if($mustPick) required @endif>
        @foreach(Tender::SEKTORI as $sektor)
            <option value="{{ $sektor }}" @selected(in_array($sektor, $selected, true))>{{ $sektor }}</option>
        @endforeach
    </select>
    <div class="form-text">
        @if($defaultForCreator !== [])
            Podrazumevano: sektor korisnika koji upisuje (<strong>{{ implode(', ', $defaultForCreator) }}</strong>).
            Možete izabrati i više sektora (Ctrl+klik).
        @elseif(auth()->user()?->hasAnyRole(['admin', 'superadmin']))
            Korisnik nema dodeljen sektor — izaberite jedan ili više sektora za ovaj tender.
        @else
            Izaberite sve sektore uključene u tender (Ctrl+klik za više).
        @endif
    </div>
</div>
