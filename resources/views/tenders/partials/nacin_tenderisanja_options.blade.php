@php
    $nacinTenderisanjaOptions = [
        'Build',
        'Build & Design',
        'Interior',
        'Design',
        'Design & Interior',
        'All in',
    ];
    $selectedNacin = $selectedNacinTenderisanja ?? null;
    if (is_string($selectedNacin) && $selectedNacin !== '' && !in_array($selectedNacin, $nacinTenderisanjaOptions, true)) {
        array_unshift($nacinTenderisanjaOptions, $selectedNacin);
    }
@endphp
@foreach($nacinTenderisanjaOptions as $option)
    <option value="{{ $option }}" @selected((string) ($selectedNacinTenderisanja ?? '') === $option)>{{ $option }}</option>
@endforeach
