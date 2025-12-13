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
            <h1>Procesi poslovanja</h1>

            <div class="mermaid">
                graph TD
                A[Lista Potencijalnih Tendera] --> B[Analiza Tendera]
                B --> C[Odluka o Tenderisanju]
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

                classDef pA fill:#ffffff,stroke:#000000,stroke-width:1px;
                classDef pB fill:#ffffff,stroke:#000000,stroke-width:1px;
                classDef pC fill:#ffffff,stroke:#000000,stroke-width:1px;
                classDef pD fill:#ffffff,stroke:#000000,stroke-width:1px;
                classDef pD1 fill:#ffffff,stroke:#000000,stroke-width:1px;
                classDef pD2 fill:#ffffff,stroke:#000000,stroke-width:1px;
            </div>
            @php
            $percentages = [
            'pT'=>90,
            'pA' => 70,
            'pB' => 50,
            'pC' => 90,
            'pD' => 30,
            'p10'=> 10,
            'p20'=> 20,
            'pD1' => 80,
            'pD2' => 60,
            ];
            @endphp

            <style>
                @foreach($percentages as $class => $percent) .mermaid svg .node. {
                        {
                        $class
                    }
                }

                rect {
                    fill: linear-gradient(to top, #4caf50 {
                                {
                                $percent
                            }
                        }

                        %, #ffffff {
                                {
                                $percent
                            }
                        }

                        %);
                    fill-opacity: 1;
                    stroke: #000;
                    stroke-width: 1px;
                }

                @endforeach
            </style>


        </div>
    </div>
</x-app-layout>