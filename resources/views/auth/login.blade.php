<x-guest-layout>

    <div class="text-center mb-6">
        <a class="navbar-brand" href="{{ url('/') }}">
            <img
                src="{{ asset('images/SC_logo_crna_slova.png') }}"
                alt="Logo"
                style="height: 95px; margin: 0 auto;"
            >
        </a>
    </div>

    <div class="bg-gray-100 flex items-center justify-center">
        <div class="bg-white rounded-2xl shadow-sm w-full max-w-md p-6">

            {{-- Naslov --}}
            <h2 class="text-2xl font-bold text-center text-gray-800 mb-6">
                {{ __('Ulogujte se') }}
            </h2>

            {{-- Session status --}}
            <x-auth-session-status class="mb-4" :status="session('status')" />

            <form method="POST" action="{{ route('login') }}">
                @csrf

                {{-- Email --}}
                <div class="mb-4">
                    <x-input-label for="email" :value="__('Email')" />
                    <x-text-input
                        id="email"
                        class="block mt-1 w-full"
                        type="email"
                        name="email"
                        :value="old('email')"
                        required
                        autofocus
                        autocomplete="username"
                    />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                {{-- Password --}}
                <div class="mb-4">
                    <x-input-label for="password" :value="__('Password')" />
                    <x-text-input
                        id="password"
                        class="block mt-1 w-full"
                        type="password"
                        name="password"
                        required
                        autocomplete="current-password"
                    />
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                {{-- Remember me --}}
                <div class="flex items-center mb-4">
                    <input
                        id="remember_me"
                        type="checkbox"
                        class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                        name="remember"
                    >
                    <label for="remember_me" class="ml-2 text-sm text-gray-600">
                        {{ __('Zapamti me') }}
                    </label>
                </div>

                {{-- Actions --}}
                <div class="flex items-center justify-between">
                    @if (Route::has('password.request'))
                        <a
                            class="underline text-sm text-gray-600 hover:text-indigo-600"
                            href="{{ route('password.request') }}"
                        >
                            {{ __('Zaboravljena lozinka?') }}
                        </a>
                    @endif

                    <x-primary-button>
                        {{ __('Log in') }}
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>

</x-guest-layout>
