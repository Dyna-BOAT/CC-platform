<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Pozdrav i potpis za email</h2>
        <p class="text-muted small mb-0">
            Redosled u poslatom mejlu: <strong>poruka</strong> &rarr; <strong>pozdrav</strong>
            &rarr; <strong>logo</strong> &rarr; <strong>tvoj potpis (ime, funkcija, kontakt)</strong>
            &rarr; <strong>mesečni paragraf</strong> &rarr; <strong>donja slika</strong>.
            Logo, paragraf i donja sliku postavlja dizajner kroz <em>Šabloni potpisa za mejlove</em>.
        </p>
    </div>

    <form method="POST" action="{{ route('signature.update') }}">
        @csrf
        @method('put')

        <div class="mb-3">
            <label for="email_greeting" class="form-label">Pozdrav (prvi red potpisa)</label>
            <input type="text" id="email_greeting" name="email_greeting" class="form-control"
                style="font-family: 'Segoe UI', Arial, 'Noto Sans', 'DejaVu Sans', sans-serif;"
                placeholder="npr. S poštovanjem,"
                value="{{ old('email_greeting', $user->email_greeting ?? 'S poštovanjem,') }}">
            <div class="form-text">Ovaj tekst stoji na početku potpisa, iznad logo-a kompanije.</div>
        </div>

        <div class="mb-3">
            <label for="signature" class="form-label">Trenutni potpis sačuvan</label>
            <textarea id="signature" name="signature" class="form-control" rows="5" readonly
                style="font-family: 'Segoe UI', Arial, 'Noto Sans', 'DejaVu Sans', sans-serif; white-space: pre-wrap;">{{ $user->email_signature }}</textarea>
        </div>

        <div class="mb-3">
            <label for="email_signature" class="form-label">Novi potpis (ime, funkcija, kontakt)</label>
            <textarea id="email_signature" name="email_signature" class="form-control" rows="6"
                placeholder="Ime i prezime&#10;Funkcija&#10;Telefon&#10;E-mail"
                style="font-family: 'Segoe UI', Arial, 'Noto Sans', 'DejaVu Sans', sans-serif; white-space: pre-wrap;">{{ old('email_signature') }}</textarea>
            <div class="form-text">Prelazi u nove redove se čuvaju i prikazuju u poslatom email-u. Pozdrav i logo NE upisuj ovde — to ide automatski.</div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj promene</button>

            @if (session('status') === 'signature-updated')
                <span class="text-success small ms-2">Sačuvano.</span>
            @endif
        </div>
    </form>
</section>
