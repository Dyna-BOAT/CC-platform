<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Promena lozinke</h2>
        <!-- <h2 class="h5">Update Password</h2> -->
        <p class="text-muted">
            Proverite da vaš nalog koristi dugu, nasumičnu lozinku kako bi ostao siguran.
        </p>
    </div>

    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        @method('put')

        <div class="mb-3">
            <label for="current_password" class="form-label">Trenutna lozinka</label>
            <!-- <label for="current_password" class="form-label">Current Password</label> -->
            <input id="current_password" name="current_password" type="password" class="form-control" autocomplete="current-password" required>
            @error('updatePassword.current_password')
                <div class="text-danger mt-1">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Nova lozinka</label>
            <!-- <label for="password" class="form-label">New Password</label> -->
            <input id="password" name="password" type="password" class="form-control" autocomplete="new-password" required>
            @error('updatePassword.password')
                <div class="text-danger mt-1">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Potvrdi lozinku</label>
            <!-- <label for="password_confirmation" class="form-label">Confirm Password</label> -->
            <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" autocomplete="new-password" required>
            @error('updatePassword.password_confirmation')
                <div class="text-danger mt-1">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj promene</button>

            @if (session('status') === 'password-updated')
                <span class="text-success small ms-2">Sačuvano.</span>
            @endif
        </div>
    </form>
</section>
