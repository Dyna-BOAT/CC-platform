@php
    $nacinObracunaOpcije = [
        'jedinica mere' => 'Jedinica mere',
        'ključ u ruke' => 'Ključ u ruke',
        'open book' => 'Open book',
    ];
    $selected = $selectedNacinObracuna ?? null;
    if ($selected === 'kljuć u ruke') {
        $selected = 'ključ u ruke';
    }
@endphp
@foreach($nacinObracunaOpcije as $value => $label)
    <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $label }}</option>
@endforeach
