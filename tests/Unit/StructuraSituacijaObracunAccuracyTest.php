<?php

namespace Tests\Unit;

use App\Services\Finance\IzlaznaSituacijaObracunService;
use App\Services\Finance\StructuraSituacijaObracunService;
use App\Support\SituacijaRekapitulacijaDiscipline;
use App\Support\SituacijaRekapitulacijaStavkeSync;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

class StructuraSituacijaObracunAccuracyTest extends TestCase
{
    public function test_allocate_to_bruto_scales_cumulative_rekap_sum(): void
    {
        $rows = SituacijaRekapitulacijaDiscipline::allocateToBruto([
            ['naziv' => 'Građevinski', 'iznos_eur' => 70],
            ['naziv' => 'Zanatski', 'iznos_eur' => 50],
        ], 120000.0);

        $this->assertEqualsWithDelta(120000.0, array_sum(array_column($rows, 'iznos_eur')), 0.0001);
        $this->assertEqualsWithDelta(70000.0, $rows[0]['iznos_eur'], 0.0001);
        $this->assertEqualsWithDelta(50000.0, $rows[1]['iznos_eur'], 0.0001);
    }

    public function test_allocate_to_bruto_scales_discipline_so_sum_matches_situacija_bruto(): void
    {
        $rows = SituacijaRekapitulacijaDiscipline::allocateToBruto([
            ['rimski' => 'I', 'naziv' => 'Građevinski', 'iznos_eur' => 30],
            ['rimski' => 'II', 'naziv' => 'Zanatski', 'iznos_eur' => 50],
            ['rimski' => 'III', 'naziv' => 'Instalacije', 'iznos_eur' => 20],
        ], 100000.0);

        $this->assertEqualsWithDelta(100000.0, array_sum(array_column($rows, 'iznos_eur')), 0.0001);
        $this->assertEqualsWithDelta(30000.0, $rows[0]['iznos_eur'], 0.0001);
        $this->assertEqualsWithDelta(50000.0, $rows[1]['iznos_eur'], 0.0001);
        $this->assertEqualsWithDelta(20000.0, $rows[2]['iznos_eur'], 0.0001);
    }

    public function test_allocate_to_bruto_puts_rounding_remainder_on_last_positive_row(): void
    {
        $rows = SituacijaRekapitulacijaDiscipline::allocateToBruto([
            ['naziv' => 'A', 'iznos_eur' => 1],
            ['naziv' => 'B', 'iznos_eur' => 1],
            ['naziv' => 'C', 'iznos_eur' => 1],
        ], 10.0);

        $this->assertEqualsWithDelta(10.0, array_sum(array_column($rows, 'iznos_eur')), 0.0001);
        $this->assertEqualsWithDelta(3.3333, $rows[0]['iznos_eur'], 0.0002);
        $this->assertEqualsWithDelta(3.3333, $rows[1]['iznos_eur'], 0.0002);
        $this->assertGreaterThan(0, $rows[2]['iznos_eur']);
    }

    public function test_allocate_to_bruto_even_splits_when_all_zero(): void
    {
        $rows = SituacijaRekapitulacijaDiscipline::allocateToBruto([
            ['naziv' => 'A', 'iznos_eur' => 0],
            ['naziv' => 'B', 'iznos_eur' => 0],
        ], 100.0);

        $this->assertEqualsWithDelta(100.0, array_sum(array_column($rows, 'iznos_eur')), 0.0001);
        $this->assertEqualsWithDelta(50.0, $rows[0]['iznos_eur'], 0.0001);
        $this->assertEqualsWithDelta(50.0, $rows[1]['iznos_eur'], 0.0001);
    }

    public function test_allocate_to_bruto_fallback_row_when_empty(): void
    {
        $rows = SituacijaRekapitulacijaDiscipline::allocateToBruto([], 12345.67);

        $this->assertCount(1, $rows);
        $this->assertSame('Izvedeni radovi', $rows[0]['naziv']);
        $this->assertEqualsWithDelta(12345.67, $rows[0]['iznos_eur'], 0.0001);
    }

    public function test_chain_for_bruto_matches_on_page_privremena_obracun(): void
    {
        $svc = new StructuraSituacijaObracunService(
            $this->createStub(IzlaznaSituacijaObracunService::class)
        );

        $bruto = 100000.0;
        $avansProc = 20.0;
        $depozitProc = 5.0;
        $kurs = 117.0;

        $chain = $svc->chainForBruto($bruto, $avansProc, $depozitProc, $kurs);

        $odbitak = round($bruto * $avansProc / 100, 2);
        $depozit = round($bruto * $depozitProc / 100, 2);
        $zaNaplatu = round($bruto - $odbitak - $depozit, 2);

        $this->assertEqualsWithDelta($bruto, $chain['f31_bruto_eur'], 0.0001);
        $this->assertEqualsWithDelta($odbitak, $chain['odbitak_avans_eur'], 0.0001);
        $this->assertEqualsWithDelta($depozit, $chain['retencija_eur'], 0.0001);
        $this->assertEqualsWithDelta($zaNaplatu, $chain['za_uplatu_eur'], 0.0001);
        $this->assertEqualsWithDelta(round($zaNaplatu * $kurs, 2), $chain['za_uplatu_rsd'], 0.01);
    }

    public function test_excel_formula_chain_equals_chain_for_bruto(): void
    {
        $svc = new StructuraSituacijaObracunService(
            $this->createStub(IzlaznaSituacijaObracunService::class)
        );

        $bruto = 85470.0855;
        $avansProc = 20.0;
        $depozitProc = 5.0;
        $kurs = 117.0;
        $chain = $svc->chainForBruto($bruto, $avansProc, $depozitProc, $kurs);

        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('rekapitulacija');
        $sheet->setCellValue('J6', $avansProc);
        $sheet->setCellValue('J7', $depozitProc);
        $sheet->setCellValue('F10', $bruto);
        $sheet->setCellValue('F11', '=SUM(F10:F10)');
        $sheet->setCellValue('F27', 0);
        $sheet->setCellValue('F23', '=F11');
        $sheet->setCellValue('F31', '=F23-F27');
        $sheet->setCellValue('F35', '=F31*$J$6/100');
        $sheet->setCellValue('F39', '=F31-F35');
        $sheet->setCellValue('F43', '=F31*$J$7/100');
        $sheet->setCellValue('F45', '=F39-F43');
        $sheet->setCellValue('D49', $kurs);
        $sheet->setCellValue('F51', '=F45*D49');

        $this->assertEqualsWithDelta($chain['f31_bruto_eur'], (float) $sheet->getCell('F31')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($chain['odbitak_avans_eur'], (float) $sheet->getCell('F35')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($chain['za_uplatu_eur'], (float) $sheet->getCell('F45')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($chain['za_uplatu_rsd'], (float) $sheet->getCell('F51')->getCalculatedValue(), 0.02);

        $priv = $ss->createSheet();
        $priv->setCellValue('D19', '=rekapitulacija!F23*rekapitulacija!D49');
        $priv->setCellValue('D20', '=rekapitulacija!F27*rekapitulacija!D49');
        $priv->setCellValue('D21', '=D19-D20');
        $priv->setCellValue('D22', '=rekapitulacija!F35*rekapitulacija!D49');
        $priv->setCellValue('D23', '=D21-D22');
        $priv->setCellValue('D24', '=rekapitulacija!F43*rekapitulacija!D49');
        $priv->setCellValue('D25', '=rekapitulacija!F51');

        $this->assertEqualsWithDelta($bruto * $kurs, (float) $priv->getCell('D21')->getCalculatedValue(), 0.02);
        $this->assertEqualsWithDelta($chain['odbitak_avans_rsd'], (float) $priv->getCell('D22')->getCalculatedValue(), 0.02);
        $this->assertEqualsWithDelta($chain['za_uplatu_rsd'], (float) $priv->getCell('D25')->getCalculatedValue(), 0.02);

        $ss->disconnectWorksheets();
    }

    public function test_ukupno_izvedeni_equals_rekap_sum_then_minus_previous_privremena(): void
    {
        $svc = new StructuraSituacijaObracunService(
            $this->createStub(IzlaznaSituacijaObracunService::class)
        );

        $kumulativ = 120000.0;
        $prethodna = 70000.0;
        $tekuca = 50000.0;
        $avansProc = 20.0;
        $depozitProc = 5.0;
        $kurs = 117.0;
        $chain = $svc->chainForBruto($tekuca, $avansProc, $depozitProc, $kurs);

        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('rekapitulacija');
        $sheet->setCellValue('J6', $avansProc);
        $sheet->setCellValue('J7', $depozitProc);
        $sheet->setCellValue('F10', 70000.0);
        $sheet->setCellValue('F11', 50000.0);
        $sheet->setCellValue('F12', '=SUM(F10:F11)');
        $sheet->setCellValue('F23', '=F12');
        $sheet->setCellValue('F24', 0);
        $sheet->setCellValue('F25', '=F23+F24');
        $sheet->setCellValue('F27', $prethodna);
        $sheet->setCellValue('F31', '=F23-F27');
        $sheet->setCellValue('F35', '=F31*$J$6/100');
        $sheet->setCellValue('F43', '=F31*$J$7/100');
        $sheet->setCellValue('F39', '=F31-F35');
        $sheet->setCellValue('F45', '=F39-F43');
        $sheet->setCellValue('D49', $kurs);
        $sheet->setCellValue('F51', '=F45*D49');

        $this->assertEqualsWithDelta($kumulativ, (float) $sheet->getCell('F12')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($kumulativ, (float) $sheet->getCell('F23')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($kumulativ, (float) $sheet->getCell('F25')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($tekuca, (float) $sheet->getCell('F31')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($chain['odbitak_avans_eur'], (float) $sheet->getCell('F35')->getCalculatedValue(), 0.0002);
        $this->assertEqualsWithDelta($chain['za_uplatu_rsd'], (float) $sheet->getCell('F51')->getCalculatedValue(), 0.02);

        $ss->disconnectWorksheets();
    }

    public function test_privremena_bruto_comes_from_rekapitulacija_not_vrednost_field(): void
    {
        $fromRekap = SituacijaRekapitulacijaStavkeSync::brutoFromSaveInput(
            'privremena',
            ['sum' => 85000.0],
            12345.0,
        );
        $this->assertSame(85000.0, $fromRekap);

        $emptyRekap = SituacijaRekapitulacijaStavkeSync::brutoFromSaveInput(
            'privremena',
            ['sum' => 0.0],
            12345.0,
        );
        $this->assertNull($emptyRekap);
    }

    public function test_avans_bruto_comes_from_vrednost_field(): void
    {
        $fromAvans = SituacijaRekapitulacijaStavkeSync::brutoFromSaveInput(
            'avans',
            ['sum' => 85000.0],
            20000.0,
        );
        $this->assertSame(20000.0, $fromAvans);
    }
}
