<?php

namespace Tests\Unit;

use App\Support\PredmerRecapGroupDetector;
use ReflectionMethod;
use Tests\TestCase;

class PredmerRecapGroupDetectorTest extends TestCase
{
    public function test_imednovana_podgrupa_ispod_ukupno_ostaje_medjuzbir(): void
    {
        $sheet = 'ViK';
        $cells = [
            'A12' => ['r' => 12, 't' => 'UKUPNO'],
            'G12' => ['r' => 12, 'f' => '=SUM(G10:G11)'],
            'A13' => ['r' => 13, 't' => 'O1 Deo B _šipovi'],
            'G13' => ['r' => 13, 'f' => '=SUM(G10:G10)'],
            'A14' => ['r' => 14, 't' => 'O2 Cevi'],
            'G14' => ['r' => 14, 'f' => '=SUM(G11:G11)'],
        ];

        $detected = $this->detect($cells, $sheet, [10 => true, 11 => true], 11, 6);
        $labels = array_map(fn (array $group) => $group['label'], $detected['groups']);

        $this->assertContains('O1 Deo B _šipovi', $labels);
        $this->assertContains('O2 Cevi', $labels);
        $this->assertNotContains('UKUPNO', $labels);
    }

    public function test_zbir_svega_ne_guta_medjuzbirove(): void
    {
        $sheet = 'ViK';
        $cells = [
            'A12' => ['r' => 12, 't' => 'O1 Deo B _šipovi'],
            'G12' => ['r' => 12, 'f' => '=SUM(G10:G10)'],
            'A13' => ['r' => 13, 't' => 'O2 Cevi'],
            'G13' => ['r' => 13, 'f' => '=SUM(G11:G11)'],
            'A14' => ['r' => 14, 't' => 'Zbir svega ukupno'],
            'H14' => ['r' => 14, 'f' => '=G12'],
        ];

        $detected = $this->detect($cells, $sheet, [10 => true, 11 => true], 11, 6);
        $labels = array_map(fn (array $group) => $group['label'], $detected['groups']);

        $this->assertSame(['O1 Deo B _šipovi', 'O2 Cevi'], $labels);
    }

    public function test_medjuzbir_izmedju_pozicija_nije_zbir_svega(): void
    {
        $sheet = 'ViK';
        $cells = [
            'A12' => ['r' => 12, 't' => 'Ukupno šipovi'],
            'G12' => ['r' => 12, 'f' => '=SUM(G10:G11)'],
            'A16' => ['r' => 16, 't' => 'Zbir svega ukupno'],
            'G16' => ['r' => 16, 'f' => '=SUM(G10:G15)'],
        ];

        $detected = $this->detect($cells, $sheet, [10 => true, 11 => true, 13 => true, 14 => true, 15 => true], 15, 6);
        $labels = array_map(fn (array $group) => $group['label'], $detected['groups']);

        $this->assertSame(['Ukupno šipovi'], $labels);
    }

    public function test_pozicija_ulazi_samo_u_najuzu_grupu(): void
    {
        $detector = new PredmerRecapGroupDetector;
        $groups = [
            ['id' => '0', 'label' => 'O1 Deo B _šipovi', 'ranges' => [[10, 15]]],
            ['id' => '1', 'label' => 'Ukupno šipovi', 'ranges' => [[10, 40]]],
        ];

        $this->assertSame(['0'], $detector->groupIdsForRow($groups, 12));
        $this->assertSame(['1'], $detector->groupIdsForRow($groups, 30));
        $this->assertSame([], $detector->groupIdsForRow($groups, 41));
    }

    public function test_pojedinacna_pozicija_nije_medjuzbir(): void
    {
        $sheet = 'O1 Deo B _šipovi';
        $cells = [
            'A12' => ['r' => 12, 't' => 'SVEGA ZEMLJANI RADOVI'],
            'G12' => ['r' => 12, 'f' => '=SUM(G10:G11)'],
            'A13' => ['r' => 13, 't' => 'Izvođenje probnih ab šipova prečnika Ø400mm'],
            'G13' => ['r' => 13, 'f' => '=E13*F13'],
            'A14' => ['r' => 14, 't' => 'Statičko ispitivanje šipova (SLT)'],
            'G14' => ['r' => 14, 'f' => '=SUM(G10:G10)'],
        ];

        $detected = $this->detect(
            $cells,
            $sheet,
            [10 => true, 11 => true, 13 => true, 14 => true],
            14,
            6,
            [13 => true, 14 => true]
        );
        $labels = array_map(fn (array $group) => $group['label'], $detected['groups']);

        $this->assertSame(['SVEGA ZEMLJANI RADOVI'], $labels);
    }

    public function test_svega_sume_na_sheetu_sipova_pokrivaju_cele_opsege(): void
    {
        $sheet = 'O1 Deo B _šipovi';
        $cells = [
            'B24' => ['r' => 24, 't' => 'SVEGA ZEMLJANI RADOVI :'],
            'F24' => ['r' => 24, 'f' => '=SUM(F17:F23)'],
            'B29' => ['r' => 29, 't' => 'Izvođenje probnih ab šipova prečnika Ø400mm'],
            'F29' => ['r' => 29, 'f' => '=D29*E29'],
            'B30' => ['r' => 30, 't' => 'Statičko ispitivanje šipova (SLT)'],
            'F30' => ['r' => 30, 'f' => '=D30*E30'],
            'B50' => ['r' => 50, 't' => 'SVEGA IZRADA ŠIPOVA :'],
            'F50' => ['r' => 50, 'f' => '=SUM(F28:F49)'],
            'B53' => ['r' => 53, 't' => 'REKAPITULACIJA RADOVA'],
            'F53' => ['r' => 53, 't' => 'EURA'],
            'B58' => ['r' => 58, 't' => 'SVEGA RADOVI BEZ PDV-A :'],
            'F58' => ['r' => 58, 'f' => '=SUM(F55:F57)'],
        ];
        $rows = [];
        foreach ([17, 18, 19, 20, 21, 22, 29, 30, 32, 36, 37, 41, 42, 44] as $row) {
            $rows[$row] = true;
        }

        $detected = $this->detect($cells, $sheet, $rows, 46, 4, $rows);
        $labels = array_map(fn (array $group) => $group['label'], $detected['groups']);

        $this->assertSame(['SVEGA ZEMLJANI RADOVI :', 'SVEGA IZRADA ŠIPOVA :'], $labels);
        $zemljani = $detected['groups'][0]['ranges'];
        $sipovi = $detected['groups'][1]['ranges'];
        $this->assertContains([17, 23], $zemljani);
        $this->assertTrue($this->rangeCovers($sipovi, 28));
        $this->assertTrue($this->rangeCovers($sipovi, 29));
        $this->assertTrue($this->rangeCovers($sipovi, 44));
        $this->assertTrue($this->rangeCovers($sipovi, 49));
        $this->assertFalse($this->rangeCovers($sipovi, 24));
    }

    /**
     * @param  array<string, array<string, mixed>>  $cells
     * @param  array<int, true>  $predmerRows
     * @param  array<int, true>  $positionRows
     * @return array{groups: list<array{id: string, label: string, ranges: list<array{0: int, 1: int}>}>, nulla_label: string}
     */
    private function detect(array $cells, string $sheet, array $predmerRows, int $maxPredmer, int $ukupnoIndex, array $positionRows = []): array
    {
        $method = new ReflectionMethod(PredmerRecapGroupDetector::class, 'detectSheet');
        $method->setAccessible(true);

        return $method->invoke(
            new PredmerRecapGroupDetector,
            $cells,
            [],
            $sheet,
            $ukupnoIndex,
            $predmerRows,
            $maxPredmer,
            $positionRows
        );
    }

    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     */
    private function rangeCovers(array $ranges, int $row): bool
    {
        foreach ($ranges as $range) {
            if ($row >= (int) $range[0] && $row <= (int) $range[1]) {
                return true;
            }
        }

        return false;
    }
}
