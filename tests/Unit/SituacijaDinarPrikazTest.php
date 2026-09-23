<?php

namespace Tests\Unit;

use App\Support\SituacijaDinarPrikaz;
use PHPUnit\Framework\TestCase;

class SituacijaDinarPrikazTest extends TestCase
{
    public function test_seven_dinar_rows_include_deposit_and_invoice_labels(): void
    {
        $priv = [
            'redni_broj' => 7,
            'rimski' => 'VII',
            'bar' => '181-26',
            'prethodna_bar' => '146-26',
            'prethodna_rsd' => 72972892.35,
            'kumulativ_rsd' => 89208620.23,
            'this_period_rsd' => 16235727.88,
            'odbitak_avans_rsd' => 4054326.68,
            'posle_avansa_rsd' => 12181401.20,
            'retencija_rsd' => 1624186.83,
            'za_uplatu_rsd' => 10557214.37,
            'depozit_procenat' => 10,
        ];
        $data = [
            'depozit_procenat' => 10,
            'avans' => ['kurs' => 117.2484],
            'avans_situacija' => [
                'bar' => 'AV024-25',
                'datum' => '21.10.2025',
            ],
        ];

        $rows = SituacijaDinarPrikaz::rows($priv, $data);

        $this->assertCount(7, $rows);
        $this->assertSame('Ukupna vrednost izvedenih radova', $rows[0]['opis']);
        $this->assertEqualsWithDelta(89208620.23, $rows[0]['bezpdv'], 0.01);
        $this->assertStringContainsString('VI privremenoj situaciji br 146-26', $rows[1]['opis']);
        $this->assertStringContainsString('VII privremenoj situaciji br: 181-26', $rows[2]['opis']);
        $this->assertStringContainsString('avansnom računu AV024-25', $rows[3]['opis']);
        $this->assertStringContainsString('21.10.2025', $rows[3]['opis']);
        $this->assertStringContainsString('117,2484din', $rows[3]['opis']);
        $this->assertStringContainsString('sedmoj privremenoj situaciji 181-26', $rows[4]['opis']);
        $this->assertSame('Zadržava se 10% na ime garancije za dobro izvršenje posla', $rows[5]['opis']);
        $this->assertEqualsWithDelta(1624186.83, $rows[5]['bezpdv'], 0.01);
        $this->assertSame('Ukupno za uplatu po situaciji', $rows[6]['opis']);
        $this->assertTrue($rows[6]['ukupno_za_placanje']);
        $this->assertEqualsWithDelta(10557214.37, $rows[6]['bezpdv'], 0.01);
    }

    public function test_deposit_row_is_always_present_even_when_zero(): void
    {
        $rows = SituacijaDinarPrikaz::rows([
            'redni_broj' => 1,
            'rimski' => 'I',
            'retencija_rsd' => 0,
        ], ['depozit_procenat' => 10]);

        $this->assertSame('Zadržava se 10% na ime garancije za dobro izvršenje posla', $rows[5]['opis']);
        $this->assertEqualsWithDelta(0.0, $rows[5]['bezpdv'], 0.001);
    }
}
