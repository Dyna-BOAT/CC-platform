@extends('layouts.app')
@include('layouts.navigation')
<x-app-layout>
    <div class="container">
        <x-slot name="header">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Profile') }}
            </h2>
            <a href="{{ route('google.user') }}" class="btn btn-sm btn-secondary">
                Poveži Gmail nalog
            </a>
        </x-slot>

        <div class="py-6">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.update-profile-information-form')
                    </div>
                </div>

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
            </div>
        </div>
        <div class="py-6">
            <!DOCTYPE html>
            <html lang="sr">

            <head>
                <meta charset="UTF-8">
                <title>Mermaid Diagram</title>
                <!-- Učitaj Mermaid.js -->
                <script type="module">
                    import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
                    mermaid.initialize({
                        startOnLoad: true
                    });
                </script>
                <style>
                    /* Primer dinamičkog CSS-a */
                    .mermaid {
                        background-color: #f9f9f9;
                        border: 1px solid #ccc;
                        border-radius: 8px;
                        padding: 10px;
                    }

                    /* Kasnije možeš dodavati klase ili inline stil preko JS */
                </style>
            </head>

            <body>

                <h1>Proces Tenderisanja</h1>

                <div class="mermaid">
                    graph TD
                    A[Lista Potencijalnih Tendera] --> B[Analiza Tendera]
                    B --> C[Odluka o Tenderisanju]
                    C --> D[Proces Tenderisanja]
                    D --> D1[Analiza tenderske dokumentacije]
                    D --> D2[Slanje upita za ponude i prikupljanje]
                    D --> D3[Priprema opšte i tehničke dokumentacije]
                    D --> D4[Izrada Dinamike]
                    D --> E[Ugovaranje sa Investitorom]
                    E --> E1[Plan Nabavke i Plan Ugovaranja]
                    E --> E2[Upiti za podugovaranje i nabavke]
                    E --> F[Odobrenje ponuda]
                    F --> G[Lista Situacija IZ]
                    G --> G1[Lista situacija ulaznih]
                    G1 --> H[Praćenje dokumentacije preko panela u toku izvođenja]
                    H --> I[Analitika u realnom vremenu i praćenje finansija]
                    I --> J[Ugovaranje sa Investitorom]
                </div>

            </body>

            </html>

        </div>
    </div>
</x-app-layout>