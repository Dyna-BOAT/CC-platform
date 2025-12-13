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
            <h1>Procesi poslovanja</h1>

            @php
            // Definiši procente za svaki node
            $percentages = [
            'pA' => 80,
            'p10' => 50,
            'pT' => 70,
            ];
            @endphp

            <div class="mermaid">
                graph TD
                C --> D[Proces Tenderisanja]:::pA
                D --> D1[Analiza tenderske dokumentacije]:::p10
                D --> D2[Slanje upita za ponude i prikupljanje]:::pT
                D --> D3[Priprema opšte i tehničke dokumentacije]:::p10
                D --> D4[Izrada Dinamike]
                D --> E[Ugovaranje sa Investitorom]:::pA
                E --> E1[Plan Nabavke i Plan Ugovaranja]:::pA
                E --> E2[Upiti za podugovaranje i nabavke]:::pT
                E --> F[Odobrenje ponuda]:::pT
                F --> G[Lista Situacija IZ]:::p10
                G --> G1[Lista situacija ulaznih]:::p10
                G1 --> H[Praćenje dokumentacije preko panela u toku izvođenja]
                H --> I[Analitika u realnom vremenu i praćenje finansija]
                I --> J[Ugovaranje sa Investitorom]
            </div>

            <style>
                /* Osnovni stil node-ova */
                .mermaid svg .node rect {
                    fill: #eee;
                    /* pozadina */
                    stroke: #333;
                    stroke-width: 1px;
                }
            </style>

            <script type="module">
                import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';

                mermaid.initialize({
                    startOnLoad: true
                });

                // Funkcija koja čeka dok se SVG generiše
                function applyFillPercentages() {
                    const percentages = @json($percentages); // Blade prosleđuje JS objekt
                    document.querySelectorAll('.mermaid svg .node').forEach(node => {
                        const classList = Array.from(node.classList);
                        classList.forEach(cls => {
                            if (percentages[cls]) {
                                const rect = node.querySelector('rect');
                                if (rect) {
                                    const height = parseFloat(rect.getAttribute('height'));
                                    const fillHeight = height * percentages[cls] / 100;
                                    const y = parseFloat(rect.getAttribute('y')) + (height - fillHeight);
                                    rect.setAttribute('y', y);
                                    rect.setAttribute('height', fillHeight);
                                    rect.setAttribute('fill', '#4caf50'); // zelena boja popunjenosti
                                }
                            }
                        });
                    });
                }

                // Obezbedi da se primeni posle renderovanja mermaid-a
                document.addEventListener("DOMContentLoaded", () => {
                    setTimeout(applyFillPercentages, 500); // mali delay da SVG bude generisan
                });
            </script>


        </div>
    </div>
</x-app-layout>