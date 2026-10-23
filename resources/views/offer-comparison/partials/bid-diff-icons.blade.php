@php
    $info = is_array($bidDiffInfo[(int) $bid->id] ?? null) ? $bidDiffInfo[(int) $bid->id] : [];
    $pozicija = function (int $n): string {
        $mod100 = $n % 100;
        $mod10 = $n % 10;
        if ($mod10 === 1 && $mod100 !== 11) {
            return 'poziciju';
        }
        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return 'pozicije';
        }

        return 'pozicija';
    };
    $marks = [
        ['key' => 'missing', 'class' => 'is-missing', 'icon' => 'bi-file-earmark-x', 'text' => 'Samo u predmeru: ova ponuda nema %d %s.'],
        ['key' => 'added', 'class' => 'is-added', 'icon' => 'bi-plus-circle', 'text' => 'Nove: %d %s ima samo ova ponuda.'],
        ['key' => 'opis', 'class' => 'is-opis', 'icon' => 'bi-pencil', 'text' => 'Izmenjen opis: %d %s.'],
        ['key' => 'cena', 'class' => 'is-cena', 'icon' => 'bi-tag', 'text' => 'Δ cena: %d %s.'],
        ['key' => 'qty', 'class' => 'is-qty', 'icon' => 'bi-hash', 'text' => 'Δ količina: %d %s.'],
    ];
@endphp
@foreach($marks as $mark)
    @php $count = (int) ($info[$mark['key']] ?? 0); @endphp
    @if($count > 0)
        @php $title = sprintf($mark['text'], $count, $pozicija($count)); @endphp
        <button type="button" class="oc-bid-info {{ $mark['class'] }}" data-bid-id="{{ (int) $bid->id }}" data-mark="{{ $mark['key'] }}" aria-label="{{ $title }}">
            <i class="bi {{ $mark['icon'] }}" aria-hidden="true"></i>
            <span>{{ $count }}</span>
        </button>
    @endif
@endforeach
