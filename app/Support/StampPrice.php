<?php

namespace App\Support;

class StampPrice
{
    /**
     * Marža ide na jediničnu. Ukupno je ta cena puta količina.
     *
     * @return array{cena: float, ukupno: float|null}
     */
    public static function apply(float $unit, float $marginPercent, ?float $qty, ?string $priceFormat = null): array
    {
        $cena = OfferPriceFormat::round($unit * (1 + ($marginPercent / 100)), $priceFormat);
        if ($cena === null) {
            $cena = round($unit * (1 + ($marginPercent / 100)), 2);
        }

        return [
            'cena' => $cena,
            'ukupno' => $qty !== null ? round($qty * $cena, 4) : null,
        ];
    }
}
