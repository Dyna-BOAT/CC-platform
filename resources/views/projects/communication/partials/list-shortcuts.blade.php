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
        ['key' => 'dopunske_ponude', 'label' => 'Dopunske ponude'],
    ];
    $compact = !empty($compact);
@endphp
@once
<style>
    .comm-list-shortcuts {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        align-items: center;
    }
    .comm-list-shortcuts .comm-list-shortcut {
        border: 1px solid #d5dee8;
        border-radius: 999px;
        padding: 0.28rem 0.75rem;
        color: #445366;
        background: #fff;
        font-size: 0.84rem;
        line-height: 1.2;
        text-decoration: none;
        display: inline-block;
    }
    .comm-list-shortcuts .comm-list-shortcut:hover {
        background: #eef3f8;
        border-color: #c5d2e0;
        color: #0b3a67;
    }
    .comm-list-shortcuts.is-compact .comm-list-shortcut {
        padding: 0.2rem 0.65rem;
        font-size: 0.78rem;
    }
</style>
@endonce
<div class="comm-list-shortcuts {{ $compact ? 'is-compact' : '' }} {{ $compact ? 'mt-2' : 'mt-2' }}">
    @foreach($commListShortcuts as $shortcut)
        <a href="{{ route('projects.communication.mail', ['project' => $project, 'lista' => $shortcut['key']]) }}#liste-poslato"
           class="comm-list-shortcut"
           title="Otvori listu {{ $shortcut['label'] }} u komunikaciji">
            {{ $shortcut['label'] }}
        </a>
    @endforeach
</div>
