@php
    $signaturePreview = app(\App\Services\EmailSignatureRenderer::class)->renderUserContactHtml($user);
@endphp
<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Pozdrav i potpis za email</h2>
        <p class="text-muted small mb-0">
            Lični deo potpisa (ime, titula, telefon, email) generiše sistem iz podataka ispod.
            Logo, mesečni tekst i donja slika dolaze iz aktivnog šablona
            (<em>Šabloni potpisa za mejlove</em>).
        </p>
    </div>

    <form method="POST" action="{{ route('signature.update') }}">
        @csrf
        @method('put')

        <div class="mb-3">
            <label for="email_greeting" class="form-label">Pozdrav (prvi red potpisa)</label>
            <input type="text" id="email_greeting" name="email_greeting" class="form-control"
                placeholder="npr. S poštovanjem,"
                value="{{ old('email_greeting', $user->email_greeting ?? 'S poštovanjem,') }}">
        </motion-div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label">Ime i prezime</label>
                <input type="text" class="form-control" value="{{ $user->name }}" readonly disabled>
                <div class="form-text">Menja se u podešavanjima profila / od strane administratora.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Email</label>
                <input type="email" class="form-control" value="{{ $user->email }}" readonly disabled>
            </div>
            <div class="col-md-6">
                <label for="signature_titula" class="form-label">Titula / funkcija</label>
                <input type="text" id="signature_titula" name="signature_titula" class="form-control"
                    placeholder="npr. Marketing Coordinator"
                    value="{{ old('signature_titula', $user->signature_titula) }}">
            </div>
            <div class="col-md-6">
                <label for="signature_phone" class="form-label">Telefon</label>
                <input type="text" id="signature_phone" name="signature_phone" class="form-control"
                    placeholder="npr. +(381) 63 644 810"
                    value="{{ old('signature_phone', $user->signature_phone) }}">
            </div>
        </div>

        @if($signaturePreview !== '')
            <div class="mb-3">
                <label class="form-label">Pregled ličnog dela potpisa</label>
                <div class="border rounded p-3 bg-light" style="overflow-x:auto;">
                    {!! $signaturePreview !!}
                </div>
            </div>
        @endif

        <div class="d-flex align-items-center gap-2">
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj promene</button>
            @if (session('status') === 'signature-updated')
                <span class="text-success small">Sačuvano.</span>
            @endif
        </div>
    </form>
</section>
