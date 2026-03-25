@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mx-auto px-4 py-6">

    <h2 class="text-2xl font-bold text-gray-800 mb-6">
        {{ $projectData->naziv_projekta }}
    </h2>

    @if(!empty($error))
        <div class="alert alert-danger">{{ $error }}</div>
    @endif
    @php
    use Illuminate\Support\Str;
    @endphp

    <div class="accordion" id="accordionPartner">
        @foreach($projectData->konto as $partner => $kontos)
        @php
        $subtotalPotrazuje = $kontos->sum('potrazuje');
        $subtotalDuguje = $kontos->sum('duguje');
        @endphp
        @php
        $parts = explode('/', $partner);
        $partnerName = trim(end($parts));
        @endphp
        <!-- Red partnera -->
        <div class="accordion-item" style="margin-bottom: 20px">
            <h2 class="accordion-header" id="heading{{ Str::before($partner, ' ') }}" >
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" 
                data-bs-target="#collapse{{ Str::before($partner, ' ') }}" aria-expanded="false" 
                aria-controls="collapse{{ Str::before($partner, ' ') }}"
                style="border-bottom: 1px solid lightgrey;" >
                    <b>{{ $partnerName }}</b>
                </button>
            </h2>
            <!-- Ukupno po partneru -->
            <table class="table table-striped m-0">
                <thead>
                    <tr class="font-semibold bg-gray-200">
                        <td colspan="2" class="text-end"><b>Ukupno</b></td>
                        <td class="text-end">Naplaceno: {{ $subtotalPotrazuje }}</td>
                        <td class="text-end">Ugovoreno: - </td>
                        <td class="text-end">Planirano: - </td>
                        <td class="text-end">Placeno: {{ $subtotalDuguje }}</td>
                    </tr>
                </thead>
            </table>
            <div id="collapse{{ Str::before($partner, ' ') }}" class="accordion-collapse collapse" aria-labelledby="heading{{ Str::before($partner, ' ') }}" data-bs-parent="#accordionPartner">
                <div class="accordion-body p-0">
                    @php
                        $sortedKontos = $kontos->sortBy(function ($k) {
                            try {
                                return \Carbon\Carbon::parse($k->datum_promene);
                            } catch (\Throwable $e) {
                                return $k->datum_promene;
                            }
                        });
                        $currentMonthKey = null;
                    @endphp
                    <table class="table table-striped m-0">
                        <thead>
                            <tr>
                                <th>Konto naziv</th>
                                <th>Opis</th>
                                <th>Datum promene</th>
                                <th class="text-end">Plaćeno</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sortedKontos as $konto)
                            @php
                                $monthKey = null;
                                $monthLabel = null;
                                try {
                                    $dt = \Carbon\Carbon::parse($konto->datum_promene);
                                    $monthKey = $dt->format('Y-m');
                                    $monthLabel = $dt->translatedFormat('F Y');
                                } catch (\Throwable $e) {
                                    $monthKey = 'nepoznato';
                                    $monthLabel = 'Nepoznat mesec';
                                }
                            @endphp
                            @if($monthKey !== $currentMonthKey)
                                @php $currentMonthKey = $monthKey; @endphp
                                <tr class="table-secondary">
                                    <td colspan="4"><strong>{{ $monthLabel }}</strong></td>
                                </tr>
                            @endif
                            <tr>
                                <td>{{ $konto->naziv_konta }}</td>
                                <td>{{ $konto->opis }}</td>
                                <td>{{ $konto->datum_promene }}</td>
                                <td class="text-end">{{ $konto->duguje }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endforeach
    </div>


</div>
@endsection