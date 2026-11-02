@php
    $commListShortcuts = [
        ['key' => 'rfi', 'label' => 'RFI'],
        ['key' => 'rfc', 'label' => 'RFC'],
        ['key' => 'ms', 'label' => 'MS'],
        ['key' => 'mts', 'label' => 'MTS'],
        ['key' => 'trm', 'label' => 'TRM'],
        ['key' => 'obavestenja', 'label' => 'Obaveštenja'],
        ['key' => 'dopisi', 'label' => 'Dopisi'],
        ['key' => 'td', 'label' => 'TD'],
        ['key' => 'dopunske_ponude', 'label' => 'Dopunske'],
    ];
    $compact = !empty($compact);
@endphp
<div class="{{ $compact ? 'd-inline-flex' : 'd-flex' }} flex-wrap gap-1 align-items-center {{ $compact ? 'ms-1' : 'mt-2' }}">
    @foreach($commListShortcuts as $shortcut)
        <a href="{{ route('projects.communication.mail', ['project' => $project, 'lista' => $shortcut['key']]) }}#liste-poslato"
           class="btn {{ $compact ? 'btn-outline-primary btn-sm py-0 px-2' : 'btn-outline-primary btn-sm' }}"
           title="Otvori listu {{ $shortcut['label'] }} u komunikaciji">
            <small>{{ $shortcut['label'] }}</small>
        </a>
    @endforeach
</div>
