@extends('layouts.app')
@include('layouts.navigation')
<x-app-layout>
    <div class="container">
        <x-slot name="header">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('auth.profile') }}
            </h2>
             <!-- Proveri da li je korisnik već povezao Google nalog i prikaži odgovarajuću poruku -->
            @if(auth()->check() && auth()->user()->google_refresh_token)
                <span class="badge bg-success me-2">Google nalog povezan</span>
                <a href="{{ route('google.user') }}" class="btn btn-sm btn-outline-secondary">
                    Poveži ponovo i odobri slike
                </a>
            @else
                <a href="{{ route('google.user') }}" class="btn btn-sm btn-secondary">
                    Poveži Google nalog
                </a>
            @endif
            <a href="{{ route('user-photos.index') }}" class="btn btn-sm btn-outline-dark ms-1">Moji albumi</a>
            <!-- Prikaz statusa nakon povratka -->
            @if(session()->has('success'))
            <div class="mt-2 p-2 bg-green-100 text-green-800 rounded">
                {{ session('success') }}
            </div>
            @endif

            @if(session()->has('error'))
            <div class="mt-2 p-2 bg-red-100 text-red-800 rounded">
                {{ session('error') }}
            </div>
            @endif
        </x-slot>

        <div class="py-6">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.update-profile-information-form')
                    </div>
                </div>

                @if(!empty($canChooseMenuTemplate))
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-3xl">
                        @include('profile.partials.menu-template')
                    </div>
                </div>
                @endif

                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.update-password-form')
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.signature')
                    </div>
                </div>

                @if(\App\Support\UserRoleAccess::canUseDocumentFaksimil($user))
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.faksimil')
                    </div>
                </div>
                @endif
            </div>
        </div>
        <div class="shadow-lg bg-warning mt-6 rounded">
            <h1>Procesi poslovanja</h1>

            <div class="mermaid">
                graph TD
                D[Lista potencijalnih klijenata - Tenderisanja]:::p80
                D --> D1[Analiza tenderske dokumentacije]:::p10
                D --> D2[Slanje upita za ponude i prikupljanje]:::70
                D --> D3[Priprema opšte i tehničke dokumentacije]:::p10
                D --> D4[Izrada Dinamike]:::p10
                D --> E[Ugovaranje sa Investitorom]:::p70
                E --> E1[Plan Nabavke i Plan Ugovaranja]:::p70
                E --> E2[Upiti za podugovaranje i nabavke]:::p90
                E --> E3[Odobrenje ponuda]:::p70
                E1 --> F[Kartice poslovnih partnera]:::p70
                E1 --> F1[Lista Situacija IZ]:::p10
                E1 --> F2[Lista situacija ulaznih]:::p10
                E1 --> G[Praćenje dokumentacije preko panela u toku izvođenja]
                G --> H[Analitika u realnom vremenu i praćenje finansija po projektu]
                H --> I[Analitika ba globalnom nivou]
                I --> J[Dalje planiranje]
            </div>

            <style>
                .mermaid svg .node rect {
                    fill: #ffffff !important;
                    /* BELA pozadina */
                    stroke: #333;
                    stroke-width: 1px;
                }

                .mermaid svg .node rect.fill-rect {
                    fill: #d3d3d3;
                    pointer-events: none;
                }

                .mermaid svg .node text {
                    pointer-events: none;
                }
            </style>

            <script type="module">
                import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
                mermaid.initialize({
                    startOnLoad: true
                });

                const percentages = {
                    'pA': 80,
                    'p10': 10,
                    'p20': 20,
                    'p30': 30,
                    'p40': 40,
                    'p50': 50,
                    'p60': 60,
                    'p70': 70,
                    'p80': 80,
                    'p90': 90,
                    'p100': 100
                };

                function applyFillPercentages() {
                    document.querySelectorAll('.mermaid svg .node').forEach(node => {
                        const rect = node.querySelector('rect');
                        const text = node.querySelector('text');
                        if (!rect || !text) return;

                        const width = parseFloat(rect.getAttribute('width'));
                        const height = parseFloat(rect.getAttribute('height'));
                        const x = parseFloat(rect.getAttribute('x'));
                        const y = parseFloat(rect.getAttribute('y'));

                        // uzmi sve klase
                        let clsList = Array.from(node.classList);
                        let pct = 0;

                        clsList.forEach(cls => {
                            // ako klasa postoji u percentages
                            if (percentages[cls]) pct = percentages[cls];
                            // ako je broj, dodaj prefix
                            else if (!isNaN(parseFloat(cls))) pct = parseFloat(cls);
                        });

                        if (pct > 0) {
                            const fillHeight = height * pct / 100;
                            const fillY = y + (height - fillHeight);

                            const fillRect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
                            fillRect.setAttribute('x', x);
                            fillRect.setAttribute('y', fillY);
                            fillRect.setAttribute('width', width);
                            fillRect.setAttribute('height', fillHeight);
                            fillRect.setAttribute('class', 'fill-rect');

                            node.insertBefore(fillRect, text);
                        }
                    });
                }

                document.addEventListener("DOMContentLoaded", () => {
                    setTimeout(applyFillPercentages, 500);
                });
            </script>
        </div>

    </div>
</x-app-layout>