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
        $priv->setCellValue('D25', '=SUM(rekapitulacija!F51)');
        $priv->setCellValue('D24', '=SUM(rekapitulacija!F43*rekapitulacija!D49)');
        $priv->setCellValue('D23', '=SUM(D24:E25)');
        $priv->setCellValue('D22', '=SUM(rekapitulacija!F35*rekapitulacija!N12)');
        $priv->setCellValue('D21', '=SUM(D22:E23)');
        $priv->setCellValue('D20', 0);
        $priv->setCellValue('D19', '=SUM(D20:E21)');
        $sheet->setCellValue('N12', $kurs);

        $this->assertEqualsWithDelta($bruto * $kurs, (float) $priv->getCell('D21')->getCalculatedValue(), 0.02);
        $this->assertEqualsWithDelta($chain['odbitak_avans_rsd'], (float) $priv->getCell('D22')->getCalculatedValue(), 0.02);
        $this->assertEqualsWithDelta($chain['za_uplatu_rsd'], (float) $priv->getCell('D25')->getCalculatedValue(), 0.02);
        $this->assertEqualsWithDelta((float) $priv->getCell('D20')->getCalculatedValue() + (float) $priv->getCell('D21')->getCalculatedValue(), (float) $priv->getCell('D19')->getCalculatedValue(), 0.02);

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

    public function test_legacy_period_equals_kumulativ_still_accumulates_for_f27(): void
    {
        $i = SituacijaRekapitulacijaStavkeSync::splitFromStored(80145.64, 80145.64, 80145.64, 0);
        $this->assertEqualsWithDelta(80145.64, $i['kumulativ'], 0.01);

        $ii = SituacijaRekapitulacijaStavkeSync::splitFromStored(93856.72, 93856.72, 93856.72, $i['kumulativ']);
        $this->assertEqualsWithDelta(174002.36, $ii['kumulativ'], 0.02);
        $this->assertEqualsWithDelta(80145.64, $ii['prethodna'], 0.02);

        $iii = SituacijaRekapitulacijaStavkeSync::splitFromStored(162462.62, 162462.62, 162462.62, $ii['kumulativ']);
        $this->assertEqualsWithDelta(336464.98, $iii['kumulativ'], 0.02);
        $this->assertEqualsWithDelta(174002.36, $iii['prethodna'], 0.02);
    }

    public function test_gosper_vii_previous_is_sum_of_period_brutos_not_last_period_only(): void
    {
        $periods = [80145.64, 93856.72, 27884.96, 89552.24, 194873.60, 135650.56];
        $running = 0.0;
        foreach ($periods as $period) {
            $split = SituacijaRekapitulacijaStavkeSync::splitFromStored($period, $period, $period, $running);
            $running = $split['kumulativ'];
        }
        $this->assertEqualsWithDelta(621963.72, $running, 0.05);

        $vii = SituacijaRekapitulacijaStavkeSync::splitFromStored(760338.51, 760338.51, 138374.81, $running);
        $this->assertEqualsWithDelta(621963.72, $vii['prethodna'], 0.05);
        $this->assertEqualsWithDelta(138374.79, $vii['period'], 0.05);
        $this->assertEqualsWithDelta(760338.51, $vii['kumulativ'], 0.05);
    }

    public function test_f27_is_last_situacija_ukupno_not_sum_of_all_periods(): void
    {
        $poslednjaPrethodna = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(621963.70, 0);
        $this->assertEqualsWithDelta(621963.70, $poslednjaPrethodna['kumulativ'], 0.01);

        $tekuca = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(760338.51, $poslednjaPrethodna['kumulativ']);
        $this->assertEqualsWithDelta(621963.70, $tekuca['prethodna'], 0.01);
        $this->assertEqualsWithDelta(138374.81, $tekuca['period'], 0.01);
        $this->assertNotEquals(80145.64 + 93856.72 + 27884.96, $tekuca['prethodna']);
    }

    public function test_fewer_previous_situacije_still_use_previous_recap_as_f27(): void
    {
        $prethodna = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(621963.70, 0);
        $this->assertEqualsWithDelta(621963.70, $prethodna['kumulativ'], 0.01);

        $vii = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(760338.51, $prethodna['kumulativ']);
        $this->assertEqualsWithDelta(621963.70, $vii['prethodna'], 0.01);
        $this->assertEqualsWithDelta(138374.81, $vii['period'], 0.01);

        $svc = new StructuraSituacijaObracunService(
            $this->createStub(IzlaznaSituacijaObracunService::class)
        );
        $chain = $svc->chainForBruto((float) $vii['period'], 25.0, 10.0, 117.3759);
        $this->assertEqualsWithDelta(34593.70, $chain['odbitak_avans_eur'], 0.02);
        $this->assertEqualsWithDelta(103781.11, $chain['posle_avansa_eur'], 0.02);
        $this->assertEqualsWithDelta(13837.48, $chain['retencija_eur'], 0.02);
        $this->assertEqualsWithDelta(89943.63, $chain['za_uplatu_eur'], 0.02);
        $this->assertEqualsWithDelta(10557214.37, $chain['za_uplatu_rsd'], 0.30);
    }

    public function test_privremena_period_is_rekap_sum_minus_previous_kumulativ(): void
    {
        $split = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(760338.51104614, 621963.69764614);

        $this->assertEqualsWithDelta(760338.51104614, $split['kumulativ'], 0.0002);
        $this->assertEqualsWithDelta(621963.69764614, $split['prethodna'], 0.0002);
        $this->assertEqualsWithDelta(138374.8134, $split['period'], 0.0002);

        $period = SituacijaRekapitulacijaStavkeSync::brutoFromSaveInput(
            'privremena',
            ['sum' => 760338.51104614],
            null,
            621963.69764614,
        );
        $this->assertEqualsWithDelta(138374.8134, $period, 0.0002);

        $svc = new StructuraSituacijaObracunService(
            $this->createStub(IzlaznaSituacijaObracunService::class)
        );
        $chain = $svc->chainForBruto((float) $period, 25.0, 10.0, 117.3759);
        $this->assertEqualsWithDelta(34593.70335, $chain['odbitak_avans_eur'], 0.01);
        $this->assertEqualsWithDelta(13837.48134, $chain['retencija_eur'], 0.01);
        $this->assertEqualsWithDelta(89943.62871, $chain['za_uplatu_eur'], 0.01);
        $this->assertEqualsWithDelta(10557214.37, $chain['za_uplatu_rsd'], 0.05);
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

    public function test_avans_l12_is_eur_and_m12_uses_avans_kurs(): void
    {
        $avansEur = 568899.20;
        $avansKurs = 117.1984;
        $sitKurs = 117.3759;
        $odbitci = [20036.41, 23464.18, 6971.24, 22388.06, 48718.40, 33912.64, 34593.70335];

        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();
        $sheet->setCellValue('N12', $avansKurs);
        $sheet->setCellValue('L12', $avansEur);
        $sheet->setCellValue('M12', '=L12*N12');
        $row = 15;
        foreach ($odbitci as $eur) {
            $sheet->setCellValue('L' . $row, $eur);
            $sheet->setCellValue('M' . $row, '=L' . $row . '*$N$12');
            $row++;
        }
        $sheet->setCellValue('L13', '=L12-SUM(L15:L21)');
        $sheet->setCellValue('M13', '=M12-SUM(M15:M21)');

        $this->assertEqualsWithDelta(66674076.01, (float) $sheet->getCell('M12')->getCalculatedValue(), 0.05);
        $this->assertEqualsWithDelta(190084.63, array_sum($odbitci), 0.02);
        $this->assertEqualsWithDelta(378814.57, (float) $sheet->getCell('L13')->getCalculatedValue(), 0.02);
        $this->assertEqualsWithDelta(4054326.68, (float) $sheet->getCell('M21')->getCalculatedValue(), 0.08);
        $this->assertNotEquals(
            round($avansEur * $sitKurs, 2),
            round((float) $sheet->getCell('M12')->getCalculatedValue(), 2)
        );

        $ss->disconnectWorksheets();
    }

    public function test_avans_rsd_uses_avans_kurs_not_situacija_kurs(): void
    {
        $svc = new StructuraSituacijaObracunService(
            $this->createStub(IzlaznaSituacijaObracunService::class)
        );

        $bruto = 138374.8134;
        $sitKurs = 117.3759;
        $avansKurs = 117.1984;
        $chain = $svc->chainForBruto($bruto, 25.0, 10.0, $sitKurs, $avansKurs);

        $this->assertEqualsWithDelta(round($bruto * 0.25 * $avansKurs, 2), $chain['odbitak_avans_rsd'], 0.05);
        $this->assertEqualsWithDelta(round($bruto * 0.75 * $sitKurs, 2), $chain['posle_avansa_rsd'], 0.05);
        $this->assertEqualsWithDelta(
            round($chain['odbitak_avans_rsd'] + $chain['posle_avansa_rsd'], 2),
            $chain['this_period_rsd'],
            0.05
        );
        $this->assertNotEquals(
            round($bruto * 0.25 * $sitKurs, 2),
            round($chain['odbitak_avans_rsd'], 2)
        );
    }

    public function test_privremena_sheet_bottom_up_matches_structura_mixed_kurs(): void
    {
        $avansProc = 25.0;
        $depozitProc = 10.0;
        $sitKurs = 117.3759;
        $avansKurs = 117.1984;
        $prethodnaEur = 621963.69764614;
        $tekuca = 138374.8134;
        $kumulativ = $prethodnaEur + $tekuca;

        $prethodnaRsd = round($prethodnaEur * 0.25 * $avansKurs + $prethodnaEur * 0.75 * $sitKurs, 2);

        $ss = new Spreadsheet;
        $rekap = $ss->getActiveSheet();
        $rekap->setTitle('rekapitulacija');
        $rekap->setCellValue('J6', $avansProc);
        $rekap->setCellValue('J7', $depozitProc);
        $rekap->setCellValue('F23', $kumulativ);
        $rekap->setCellValue('F27', $prethodnaEur);
        $rekap->setCellValue('F31', '=F23-F27');
        $rekap->setCellValue('F35', '=F31*$J$6/100');
        $rekap->setCellValue('F39', '=F31-F35');
        $rekap->setCellValue('F43', '=F31*$J$7/100');
        $rekap->setCellValue('F45', '=F39-F43');
        $rekap->setCellValue('D49', $sitKurs);
        $rekap->setCellValue('N12', $avansKurs);
        $rekap->setCellValue('F51', '=F45*D49');

        $priv = $ss->createSheet();
        $priv->setCellValue('D25', '=SUM(rekapitulacija!F51)');
        $priv->setCellValue('D24', '=SUM(rekapitulacija!F43*rekapitulacija!D49)');
        $priv->setCellValue('D23', '=SUM(D24:E25)');
        $priv->setCellValue('D22', '=SUM(rekapitulacija!F35*rekapitulacija!N12)');
        $priv->setCellValue('D21', '=SUM(D22:E23)');
        $priv->setCellValue('D20', $prethodnaRsd);
        $priv->setCellValue('D19', '=SUM(D20:E21)');

        $d19 = (float) $priv->getCell('D19')->getCalculatedValue();
        $d20 = (float) $priv->getCell('D20')->getCalculatedValue();
        $d21 = (float) $priv->getCell('D21')->getCalculatedValue();
        $d22 = (float) $priv->getCell('D22')->getCalculatedValue();
        $d23 = (float) $priv->getCell('D23')->getCalculatedValue();
        $d25 = (float) $priv->getCell('D25')->getCalculatedValue();
        $f35 = (float) $rekap->getCell('F35')->getCalculatedValue();
        $f51 = (float) $rekap->getCell('F51')->getCalculatedValue();

        $this->assertEqualsWithDelta($prethodnaRsd, $d20, 0.02);
        $this->assertNotEquals(round($prethodnaEur * $sitKurs, 2), round($d20, 2));
        $this->assertEqualsWithDelta($f35 * $avansKurs, $d22, 0.05);
        $this->assertEqualsWithDelta($f51, $d25, 0.05);
        $this->assertEqualsWithDelta($d22 + $d23, $d21, 0.05);
        $this->assertEqualsWithDelta($d20 + $d21, $d19, 0.05);

        $ss->disconnectWorksheets();
    }
}
