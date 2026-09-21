<?php

namespace Tests\Unit;

use App\Models\OfferComparison;
use App\Services\OfferComparison\OfferComparisonExcelWriter;
use App\Services\Predmer\PredmerExcelReader;
use PHPUnit\Framework\TestCase;

class OfferComparisonExcelWriterTest extends TestCase
{
    public function test_writes_predmer_headers_and_selected_prices(): void
    {
        $comparison = new OfferComparison(['title' => 'Analiza test']);
        $comparison->id = 9;

        $path = (new OfferComparisonExcelWriter)->write($comparison, [
            'total' => 800.0,
            'lines' => [
                [
                    'included' => true,
                    'redni_broj' => '1',
                    'sifra' => 'A.1',
                    'opis' => 'Beton C25/30 u temeljima',
                    'jm' => 'm3',
                    'kolicina' => 10,
                    'cena' => 80,
                    'ukupno' => 800,
                    'isporuka' => 'franco magacin',
                    'source' => 'Acme',
                ],
                [
                    'included' => false,
                    'opis' => 'Preskočena nova pozicija',
                ],
            ],
        ], 'Predmer');

        try {
            $rows = (new PredmerExcelReader)->readFile($path);
            $this->assertCount(1, $rows);
            $cells = $rows[0]['cells'];
            $this->assertSame('Beton C25/30 u temeljima', (string) ($cells['opis'] ?? ''));
            $this->assertSame('A.1', (string) ($cells['sifra'] ?? ''));
            $this->assertEquals(10, (float) ($cells['kolicina'] ?? 0));
            $this->assertEquals(80, (float) ($cells['cena'] ?? $cells['jedinicna_cena'] ?? 0));
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
