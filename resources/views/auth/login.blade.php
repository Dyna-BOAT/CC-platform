@extends('layouts.app')

@section('content')

<div class="w-full max-w-md bg-white rounded-xl shadow-md p-6">

    {{-- Logo --}}
    <div class="text-center mb-6">
        <a href="{{ url('/') }}">
            <img
                src="{{ asset('images/SC_logo_crna_slova.png') }}"
                alt="Logo"
                style="height: 95px; margin: 0 auto;"
            >
        </a>
    </div>

    <h2 class="text-2xl font-bold text-center mb-6">
        Ulogujte se
    </h2>

    {{-- Session status --}}
    @if (session('status'))
        <div class="mb-4 text-sm text-green-600">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        {{-- Email --}}
        <div class="mb-4">
            <label for="email" class="block text-sm font-medium text-gray-700">
                Email
            </label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
            >
            @error('email')
                <div class="text-sm text-red-600 mt-1">{{ $message }}</div>
            @enderror
        </div>

        {{-- Password --}}
        <div class="mb-4">
            <label for="password" class="block text-sm font-medium text-gray-700">
                Password
            </label>
            <input
                id="password"
                type="password"
                name="password"
                required
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
            >
            @error('password')
                <div class="text-sm text-red-600 mt-1">{{ $message }}</div>
            @enderror
        </div>

        {{-- Remember me --}}
        <div class="flex items-center mb-4">
            <input
                id="remember"
                type="checkbox"
                name="remember"
                class="rounded border-gray-300"
            >
            <label for="remember" class="ml-2 text-sm text-gray-600">
                Zapamti me
            </label>
        </div>

        {{-- Actions --}}
        <div class="flex items-center justify-between">
            @if (Route::has('password.request'))
                <a
                    href="{{ route('password.request') }}"
                    class="text-sm text-gray-600 underline"
                >
                    Zaboravljena lozinka?
                </a>
            @endif

            <button
                type="submit"
                class="px-4 py-2 bg-indigo-600 text-white rounded-md"
            >
                Log in
            </button>
        </div>
    </form>

</div>

@endsection
