<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Promena potpisa korisnika</h2>
    </div>

    <form method="POST" action="{{ route('signature.update') }}">
        @csrf
        @method('put')

        <div class="mb-3">
            <label for="signature" class="form-label">Trenutni potpis sačuvan</label>
            <textarea id="signature" name="signature" class="form-control" rows="5" readonly
                style="font-family: 'Segoe UI', Arial, 'Noto Sans', 'DejaVu Sans', sans-serif; white-space: pre-wrap;">{{ $user->email_signature }}</textarea>
        </div>

        <div class="mb-3">
            <label for="email_signature" class="form-label">Novi potpis email poruke</label>
            <textarea id="email_signature" name="email_signature" class="form-control" rows="6" required
                placeholder="Ime i prezime&#10;Funkcija&#10;Telefon&#10;E-mail"
                style="font-family: 'Segoe UI', Arial, 'Noto Sans', 'DejaVu Sans', sans-serif; white-space: pre-wrap;"></textarea>
            <div class="form-text">Prelazi u nove redove se čuvaju i prikazuju u poslatom email-u.</div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj promene</button>

            @if (session('status') === 'signature-updated')
                <span class="text-success small ms-2">Sačuvano.</span>
            @endif
        </div>
    </form>
</section>
