<?php

namespace Tests\Unit;

use App\Models\OfferComparison;
use App\Support\NultaKalkulacija;
use Tests\TestCase;

class NultaKalkulacijaTest extends TestCase
{
    public function test_nulta_je_sirova_a_fi_ide_na_zbir(): void
    {
        $comparison = new OfferComparison;
        $comparison->tender_id = 0;
        $comparison->meta = [
            'nulta_fi' => [
                '5' => ['margin_percent' => 10],
            ],
        ];

        $this->assertSame(10.0, NultaKalkulacija::percent($comparison, 5));
        $this->assertSame(110.0, NultaKalkulacija::withFi(100.0, 10.0));
        $this->assertSame(100.0, NultaKalkulacija::withFi(100.0, null));
        $this->assertSame(17.16, NultaKalkulacija::withFi(7.16 + 10.0, null));
    }

    public function test_bez_sacuvanog_procenta_faktor_je_jedan(): void
    {
        $comparison = new OfferComparison;
        $comparison->tender_id = 0;
        $comparison->meta = [];

        $this->assertNull(NultaKalkulacija::percent($comparison, 1));
        $this->assertSame(1.0, NultaKalkulacija::factor(null));
    }
}
