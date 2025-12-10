<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Promena potpisa korisnika {{ $user->name }} ID: {{ $user->id }}</h2>
    </div>

    <form method="POST" action="{{ route('signature.update') }}">
        @csrf
        @method('put')

        <div class="mb-3">
            <label for="signature" class="form-label">Trenutni potpis sačuvan</label>
            <!-- <label for="current_password" class="form-label">Current Password</label> -->
            <input id="signature" name="signature" type="textarea" class="form-control" value="{{ $user->email_signature }}" inactive>
        </div>

        <div class="mb-3">
            <label for="email_signature" class="form-label">Novi potpis email poruke</label>
            <!-- <label for="password" class="form-label">New Password</label> -->
            <input id="email_signature" name="email_signature" type="textarea" class="form-control" required value="">
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj promene</button>

            @if (session('status') === 'signature-updated')
                <span class="text-success small ms-2">Sačuvano.</span>
            @endif
        </div>
    </form>
</section>
