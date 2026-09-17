@extends('layouts.app')
@section('content')
        <div class="overflow-hidden w-full">
                <div class="col-md-12 text-center float-left mb-0-auto">
                    <h1 class="mb-1"></h1>
                     <a class="navbar-brand" href="{{ url('/') }}">
                        <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" style="height: 150px;">
                    </a>
                    <p class="mb-12 text-[#706f6c] dark:text-[#A1A09A]" style="font-size: 25px;">"Creativity is nothing but the way to solve new problems."<br /> - Diana Santos</p>
                </div>
                <div class="col-md-12 mb-4 text-center">
    
                      @if (Route::has('login'))
                        <nav class="items-center mb-4">
                            @auth
                                <a
                                    href="{{ url('/dashboard') }}"
                                    class="btn btn-warning btn-block btn-outline-dark"
                                >
                                    {{ __('auth.welcome') }}
                                </a>
                            @else
                                <a
                                    href="{{ route('login') }}"
                                    class="btn btn-warning btn-block btn-outline-dark"
                                >
                                     {{ __('auth.login') }}
                                </a>

                                @if (Route::has('register'))
                                 <a
                                        href="{{ route('register') }}"
                                        class="btn btn-outline-dark">
                                        {{ __('auth.register') }}
                                    </a>
                                @endif
                            @endauth
                        </nav>
                    @endif
                    <div class=""></div>
                </div>
        </div>

        @if (Route::has('login'))
            <div class="h-14.5 hidden lg:block"></div>
        @endif
@endsection