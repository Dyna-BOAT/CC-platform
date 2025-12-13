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
            $percentages = [
            'pA' => 80,
            'p10' => 10,
            'p20' => 20,
            'p30' => 30,
            'p40' => 40,
            'p50' => 50,
            'p60' => 60,
            'p70' => 70,
            'p80' => 80,
            'p90' => 90,
            'p100' => 100,
            ];
            @endphp

            <div class="mermaid">
                graph TD
                C --> D[Proces Tenderisanja]:::p80
                D --> D1[Analiza tenderske dokumentacije]:::p10
                D --> D2[Slanje upita za ponude i prikupljanje]:::70
                D --> D3[Priprema opšte i tehničke dokumentacije]:::p10
                D --> D4[Izrada Dinamike]:::p10
                D --> E[Ugovaranje sa Investitorom]:::p70
                E --> E1[Plan Nabavke i Plan Ugovaranja]:::p70
                E --> E2[Upiti za podugovaranje i nabavke]:::p90
                E --> F[Odobrenje ponuda]:::p70
                F --> G[Lista Situacija IZ]:::p10
                G --> G1[Lista situacija ulaznih]:::p10
                G1 --> H[Praćenje dokumentacije preko panela u toku izvođenja]
                H --> I[Analitika u realnom vremenu i praćenje finansija]
                I --> J[Ugovaranje sa Investitorom]
            </div>
            <style>
                .mermaid svg .node rect {
                    fill: #ffffff;
                    /* bela pozadina */
                    stroke: #333;
                    stroke-width: 1px;
                }

                /* Popunjenost svetlo sivom bojom */
                .mermaid svg .node rect.fill-rect {
                    fill: #d3d3d3;
                    /* svetlo siva */
                    pointer-events: none;
                }

                /* Tekst ostaje iznad fill rect */
                .mermaid svg .node text {
                    pointer-events: none;
                }
            </style>

            <script type="module">
                import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
                mermaid.initialize({
                    startOnLoad: true
                });

                function applyFillPercentages() {
                    const percentages = @json($percentages);
                    document.querySelectorAll('.mermaid svg .node').forEach(node => {
                        const rect = node.querySelector('rect');
                        const text = node.querySelector('text');
                        if (!rect || !text) return;

                        const width = parseFloat(rect.getAttribute('width'));
                        const height = parseFloat(rect.getAttribute('height'));
                        const x = parseFloat(rect.getAttribute('x'));
                        const y = parseFloat(rect.getAttribute('y'));

                        // Proveri da li nod ima klasu u percentages
                        let applied = false;
                        node.classList.forEach(cls => {
                            if (percentages[cls]) {
                                const fillHeight = height * percentages[cls] / 100;
                                const fillY = y + (height - fillHeight);

                                const fillRect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
                                fillRect.setAttribute('x', x);
                                fillRect.setAttribute('y', fillY);
                                fillRect.setAttribute('width', width);
                                fillRect.setAttribute('height', fillHeight);
                                fillRect.setAttribute('class', 'fill-rect');

                                node.insertBefore(fillRect, text);
                                applied = true;
                            }
                        });

                        // Ako nod nema klasu ili klasa nije u percentages, ne dodaj ništa
                        // Pozadina ostaje bela (#ffffff) iz CSS-a
                    });
                }


                document.addEventListener("DOMContentLoaded", () => {
                    setTimeout(applyFillPercentages, 500);
                });
            </script>


        </div>
    </div>
</x-app-layout>