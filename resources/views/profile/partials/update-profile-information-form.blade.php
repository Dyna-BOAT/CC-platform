<section class="mb-5">
    <div class="mb-3">
        <h2 class="h5">Korisnički nalog</h2>
        <!-- <h2 class="h5">Profile information</h2> -->
        <p class="text-muted">Ažurirajte informacije o svom profilu i email adresu..</p>
        <!-- <p class="text-muted">Update your account's profile information and email address.</p> -->
    </div>

    <!-- Form for sending verification email -->
    <form id="send-verification" method="POST" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <!-- Profile update form -->
    <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('patch')

        <div class="mb-3">
            <label for="name" class="form-label">Ime</label>
            <input id="name" name="name" type="text" class="form-control" value="{{ old('name', $user->name) }}" required autofocus autocomplete="name">
            @error('name')
                <div class="text-danger mt-1">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input id="email" name="email" type="email" class="form-control" value="{{ old('email', $user->email) }}" required autocomplete="username">
            @error('email')
                <div class="text-danger mt-1">{{ $message }}</div>
            @enderror

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div class="mt-2">
                    <p class="small text-muted mb-1">
                        Your email address is unverified.
                        <button form="send-verification" class="btn btn-link p-0 align-baseline">Click here to re-send the verification email.</button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="text-success small mt-1">
                            A new verification link has been sent to your email address.
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="mb-3">
            <label class="form-label d-block mb-2">Office (pregled)</label>
            @php
                $offices = [
                    'Srbija' => (bool) ($user->office_srbija ?? false),
                    'Hrvatska' => (bool) ($user->office_hrvatska ?? false),
                    'Makedonija' => (bool) ($user->office_makedonija ?? false),
                    'Crna Gora' => (bool) ($user->office_crna_gora ?? false),
                    'SM Net' => (bool) ($user->office_sm_net ?? false),
                ];
                $activeOffices = array_keys(array_filter($offices));
            @endphp
            @if(!empty($activeOffices))
                @foreach($activeOffices as $office)
                    <span class="badge bg-primary me-1">{{ $office }}</span>
                @endforeach
            @else
                <span class="text-muted small">Nema dodeljenih office-a.</span>
            @endif
            <div class="small text-muted mt-1">Office se podešava na strani „Upravljaj korisnicima“.</div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark"><small>Sacuvaj promene</small></button>

            @if (session('status') === 'profile-updated')
                <span class="text-success small ms-2">Sacuvano.</span>
                <span class="text-success small ms-2">Saved.</span>
            @endif
        </div>
    </form>
</section>
