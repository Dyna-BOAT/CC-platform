@extends('layouts.app')

@section('content')
<div class="flex flex-col items-center justify-center min-h-screen bg-gray-100 px-4">
    <!-- Logo -->
    <a href="{{ url('/') }}" class="mb-6">
        <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" class="h-36">
    </a>

    <!-- Login Card -->
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm p-6">
        <h2 class="text-2xl font-bold text-center text-gray-800 mb-6">
            {{ __('Ulogujte se') }}
        </h2>

        <!-- Session Status -->
        <x-auth-session-status class="mb-4" :status="session('status')" />

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <!-- Email -->
            <div class="mb-4">
                <x-input-label for="email" :value="__('Email')" class="text-gray-700 font-medium" />
                <x-text-input 
                    id="email"
                    type="email"
                    name="email"
                    :value="old('email')"
                    required
                    autofocus
                    autocomplete="username"
                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />
                <x-input-error :messages="$errors->get('email')" class="mt-2 text-red-500 text-sm" />
            </div>

            <!-- Password -->
            <div class="mb-4">
                <x-input-label for="password" :value="__('Lozinka')" class="text-gray-700 font-medium" />
                <x-text-input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />
                <x-input-error :messages="$errors->get('password')" class="mt-2 text-red-500 text-sm" />
            </div>

            <!-- Remember Me -->
            <div class="flex items-center mb-4">
                <input id="remember_me" type="checkbox" name="remember" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                <label for="remember_me" class="ml-2 text-sm text-gray-600">{{ __('Zapamti me') }}</label>
            </div>

            <!-- Actions -->
            <div class="flex items-center justify-between">
                @if (Route::has('password.request'))
                    <a class="text-sm text-gray-600 underline hover:text-indigo-600" href="{{ route('password.request') }}">
                        {{ __('Zaboravljena lozinka?') }}
                    </a>
                @endif

                <x-primary-button class="ml-4 px-6 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    {{ __('Prijava') }}
                </x-primary-button>
            </div>
        </form>
    </div>
</div>
@endsection