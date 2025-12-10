
@foreach($items as $index => $item)
    @if(auth()->user()->hasRole(['superadmin', 'Direktor']))
        @include('plan.ugovaranja.direktor.grupa', ['item' => $item, 'index' => $index])
    @elseif(auth()->user()->hasRole(['Rukovodilac službe pravne', 'Referet pravne sluzbe']))
        @include('plan.ugovaranja.ps', ['item' => $item, 'index' => $index])
    @elseif(auth()->user()->hasRole('Koordinator projekta'))
        @include('plan.ugovaranja.pm.grupa', ['item' => $item, 'index' => $index])
    @elseif(auth()->user()->hasRole(['Rukovodilac službe tehnicke pripreme', 'Referent tehnicke pripreme']))
        @include('plan.ugovaranja.tp', ['item' => $item, 'index' => $index])
    @endif
@endforeach