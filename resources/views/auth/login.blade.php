@extends('layouts.app')
<x-guest-layout>
    @section('content')
    <div>
         <a class="navbar-brand" href="{{ url('/') }}"  style="margin:0 auto";>
            <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" style="height: 175px;">
        </a>
    </div>
    <div class="min-h-screen items-center justify-center bg-gray-100" style="margin: 0 auto; max-width: 400px; padding: 20px;">
        <div class="bg-white rounded-2xl shadow-sm" style="padding: 20px; min-height:max-content">
            
            <!-- Naslov -->
            <h2 class="text-2xl font-bold text-center text-gray-800 mb-6">
                {{ __('Ulogujte se') }}
            </h2>

            <!-- Session Status -->
            <x-auth-session-status class="mb-4" :status="session('status')" />

            <form method="POST" action="{{ route('login') }}" class="text-center">
                @csrf

                <!-- Email Address -->
                <div class="mb-4">
                    <x-input-label for="email" :value="__('Email')" class="text-gray-700 font-medium" /><br />
                    <x-text-input 
                        id="email" 
                        class="block mt-1 w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" 
                        type="email" 
                        name="email" 
                        :value="old('email')" 
                        required autofocus autocomplete="username" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2 text-red-500 text-sm" />
                </div>

                <!-- Password -->
                <div class="mb-4">
                    <x-input-label for="password" :value="__('Password')" class="text-gray-700 font-medium" /><br />
                    <x-text-input 
                        id="password" 
                        class="block mt-1 w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" 
                        type="password" 
                        name="password" 
                        required autocomplete="current-password" />
                    <x-input-error :messages="$errors->get('password')" class="mt-2 text-red-500 text-sm" />
                </div>

                <!-- Remember Me -->
                <div class="flex items-center mb-4">
                    <input id="remember_me" type="checkbox" 
                           class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" 
                           name="remember">
                    <label for="remember_me" class="ms-2 text-sm text-gray-600">
                        {{ __('Zapamti me') }}
                    </label>
                </div>

                <!-- Actions -->
                <div class="flex items-center justify-between">
                    @if (Route::has('password.request'))
                        <a class="underline text-sm text-gray-600 hover:text-indigo-600" href="{{ route('password.request') }}">
                            {{ __('Zaboravljena lozinka?') }}
                        </a> <br />
                    @endif

                    <x-primary-button class="btn btn-warning btn-outline-dark mb-2 col-md-6">
                        {{ __('Log in') }}
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>
    @endsection
</x-guest-layout>