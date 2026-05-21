{{-- $stavka: DinamikaIzvodjenja; opciono $compact (truthy) = samo ikonica --}}
@if(!empty($stavka->dopunska_ponuda))
    <span class="badge bg-warning text-dark {{ empty($compact) ? 'mb-1' : '' }} {{ $badgeClass ?? '' }}"
          title="Stavka je označena kao dopunska ponuda – obaveštenje je poslato Referentu tehničke pripreme">
        <i class="bi bi-stars"></i>{{ empty($compact) ? ' Dopunska ponuda' : '' }}
    </span>
@endif
