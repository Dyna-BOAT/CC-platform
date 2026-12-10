<?php

namespace Tests\Unit;

use App\Http\Controllers\OfferComparisonController;
use ReflectionMethod;
use Tests\TestCase;

class RecapManualOpisTest extends TestCase
{
    public function test_upisan_opis_menja_van_grupa(): void
    {
        $recap = $this->apply([
            'sheets' => [[
                'label' => 'ViK',
                'groups' => [
                    ['label' => 'O2 Cevi', 'base' => 10, 'fi' => 11],
                    ['label' => 'Van grupa', 'base' => 20, 'fi' => 22],
                ],
            ]],
        ], ['ViK' => 'O1 Deo B _šipovi']);

        $labels = array_column($recap['sheets'][0]['groups'], 'label');
        $this->assertSame(['O2 Cevi', 'O1 Deo B _šipovi'], $labels);
        $this->assertSame(20, $recap['sheets'][0]['groups'][1]['base']);
    }

    public function test_upisan_opis_pravi_grupu_kad_sheet_nema_nijednu(): void
    {
        $recap = $this->apply([
            'sheets' => [[
                'label' => 'ViK',
                'base' => 100,
                'fi' => 110,
                'margin_label' => '10%',
                'groups' => [],
            ]],
        ], ['ViK' => 'O1 Deo B _šipovi']);

        $this->assertCount(1, $recap['sheets'][0]['groups']);
        $this->assertSame('O1 Deo B _šipovi', $recap['sheets'][0]['groups'][0]['label']);
        $this->assertSame(100.0, $recap['sheets'][0]['groups'][0]['base']);
        $this->assertSame(110.0, $recap['sheets'][0]['groups'][0]['fi']);
    }

    /**
     * @param  array<string, mixed>  $recap
     * @param  array<string, string>  $manual
     * @return array<string, mixed>
     */
    private function apply(array $recap, array $manual): array
    {
        $method = new ReflectionMethod(OfferComparisonController::class, 'applyManualRecapOpis');
        $method->setAccessible(true);

        return $method->invoke(new OfferComparisonController, $recap, $manual);
    }
}
