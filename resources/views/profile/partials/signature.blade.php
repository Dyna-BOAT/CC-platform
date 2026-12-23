@php
    $renderer = app(\App\Services\EmailSignatureRenderer::class);
    $signaturePreview = $renderer->renderPreviewHtml($user);
@endphp
<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Pozdrav i potpis za email</h2>
        <p class="text-muted small mb-2">
            U svakom mejlu iz aplikacije automatski se dodaje potpis ispod vašeg teksta.
            Redosled je uvek isti:
        </p>
        <ol class="text-muted small mb-0">
            <li><strong>Pozdrav</strong> — vi birate na svom nalogu (npr. <em>S poštovanjem,</em> ili <em>Srdačan pozdrav,</em>)</li>
            <li>Logo firme (iz aktivnog šablona)</li>
            <li><strong>Vaš red:</strong> ime i prezime · titula · email <span class="text-muted">(telefon ispod, ako je unet)</span></li>
            <li><strong>Firma:</strong> naziv i logo firme · vaša adresa (država kancelarije) · sajt. Naziv i logo prate izgled sačuvan za firmu.</li>
            <li>Mesečni naslov, tekst i donja slika (iz aktivnog šablona — menja Dizajner / admin)</li>
        </ol>
    </div>

    <form method="POST" action="{{ route('signature.update') }}">
        @csrf
        @method('put')

        <div class="mb-3">
            <label for="email_greeting" class="form-label">Pozdrav <span class="text-muted">(samo ovo sami birate)</span></label>
            <input type="text" id="email_greeting" name="email_greeting" class="form-control"
                placeholder="npr. S poštovanjem,"
                value="{{ old('email_greeting', $user->email_greeting ?? 'S poštovanjem,') }}">
            <div class="form-text">Prikazuje se kao prvi red iznad potpisa, pre logotipa i podataka o vama.</div>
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
                    placeholder="npr. Koordinator digitalizacije"
                    value="{{ old('signature_titula', $user->signature_titula) }}">
            </div>
            <div class="col-md-6">
                <label for="signature_phone" class="form-label">Telefon <span class="text-muted">(opciono)</span></label>
                <input type="text" id="signature_phone" name="signature_phone" class="form-control"
                    placeholder="npr. +(381) 63 644 810"
                    value="{{ old('signature_phone', $user->signature_phone) }}">
            </div>
            <div class="col-12">
                <label for="signature_address" class="form-label">Adresa</label>
                <textarea id="signature_address" name="signature_address" class="form-control" rows="2" maxlength="500"
                    placeholder="npr. Ilica 1, 10000 Zagreb, Hrvatska">{{ old('signature_address', $user->signature_address) }}</textarea>
                <div class="form-text">Adresa kancelarije u državi iz koje šaljete mejl. Ako ostane prazna, u potpisu ide adresa iz šablona.</div>
            </div>
        </div>

        @if($signaturePreview !== '')
            <div class="mb-3">
                <label class="form-label">Pregled potpisa u mejlu</label>
                <div class="border rounded p-3 bg-light" style="overflow-x:auto;max-width:560px;">
                    {!! $signaturePreview !!}
                </div>
                <div class="form-text">
                    Red firme i mesečni tekst dolaze iz aktivnog šablona
                    (<em>Kontrolni panel → Šabloni potpisa za mejlove</em>).
                </div>
            </div>
        @else
            <div class="alert alert-info small">
                Za pun pregled potpisa administrator treba da aktivira šablon potpisa i da popunite titulu na profilu.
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
