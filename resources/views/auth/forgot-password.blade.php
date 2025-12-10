@extends('layouts.guest')
@section('content')
<x-guest-layout>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />
    <div>
        <div class="mb-4 text-sm text-gray-600">
            {{ __('Zaboravljena lozinka? Nema problema. Samo nam ostavite svoju adresu e-pošte i poslaćemo vam link za resetovanje lozinke putem mejla, koji će vam omogućiti da izaberete novu.') }}
        </div>
        <form method="POST" action="{{ route('password.email') }}">
            @csrf

            <!-- Email Address -->
            <div>
                <x-input-label for="email" :value="__('Email')" />
                <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus />
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <x-primary-button>
                    {{ __('Email Password Reset Link') }}
                </x-primary-button>
            </div>
        </form>
    </div>

</x-guest-layout>
