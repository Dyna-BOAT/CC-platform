@extends('layouts.app')

@section('content')
<div class="text-center mb-4">
    <a class="navbar-brand" href="{{ url('/') }}">
        <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" style="height: 95px;">
    </a>
</div>

<div class="d-flex justify-content-center">
    <div class="card p-4" style="width:100%; max-width:400px;">

        <h2 class="h4 text-center mb-4">{{ __('auth.login') }}</h2>

        @if(session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="mb-3">
                <label for="email" class="form-label">{{ __('auth.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="form-control">
                @error('email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">{{ __('auth.password') }}</label>
                <x-password-input id="password" name="password" required autocomplete="current-password" />
                @error('password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>

            <div class="form-check mb-3">
                <input id="remember_me" type="checkbox" name="remember" class="form-check-input">
                <label for="remember_me" class="form-check-label">{{ __('auth.remember_me') }}</label>
            </div>

            <div class="d-flex justify-content-between align-items-center">
                @if (Route::has('password.request'))
                    <a class="small" href="{{ route('password.request') }}">{{ __('auth.forgot_password') }}</a>
                @endif

                <button type="submit" class="btn btn-warning btn-outline-dark">{{ __('auth.login') }}</button>
            </div>
        </form>

    </div>
</div>

@endsection