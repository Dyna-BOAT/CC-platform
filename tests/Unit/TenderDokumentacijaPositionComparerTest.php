<?php

namespace Tests\Unit;

use App\Services\OfferComparison\OfferPdfItemsParser;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Services\Tender\TenderDokumentacijaPositionComparer;
use PHPUnit\Framework\TestCase;

class TenderDokumentacijaPositionComparerTest extends TestCase
{
    private function comparer(): TenderDokumentacijaPositionComparer
    {
        return new TenderDokumentacijaPositionComparer(
            $this->createMock(PredmerExcelReader::class),
            $this->createMock(PredmerRowNormalizer::class),
            $this->createMock(OfferPdfItemsParser::class),
        );
    }

    public function test_match_by_opis_marks_new_and_unique(): void
    {
        $svc = $this->comparer();
        $a = [
            ['opis' => 'Granitna keramika 60x60 u kupatilu', 'sifra' => '7.1', 'poz' => '12', 'cena' => 18.0, 'kolicina' => 10.0, 'isporuka' => null],
            ['opis' => 'Beton C25/30 u temeljima', 'sifra' => '3.1', 'poz' => '4', 'cena' => 85.0, 'kolicina' => 50.0, 'isporuka' => 'franco gradilište'],
        ];
        $b = [
            ['opis' => 'Granitna keramika 60x60 u kupatilu, lepilo C2TE', 'sifra' => '7.1', 'poz' => '12', 'cena' => 22.0, 'kolicina' => 10.0, 'isporuka' => 'franco gradilište'],
            ['opis' => 'Aluminijumska fasada sa termo prekidom', 'sifra' => '9.9', 'poz' => '88', 'cena' => 40.0, 'kolicina' => 4.0, 'isporuka' => null],
        ];

        $rows = $svc->matchRows($a, $b);
        $kinds = array_column($rows, 'kind');

        $this->assertContains('unique_b', $kinds);
        $this->assertContains('unique_a', $kinds);
        $this->assertContains('opis_changed', $kinds);

        $nova = null;
        $samoA = null;
        $changed = null;
        foreach ($rows as $row) {
            if ($row['kind'] === 'unique_b') {
                $nova = $row;
            }
            if ($row['kind'] === 'unique_a') {
                $samoA = $row;
            }
            if ($row['kind'] === 'opis_changed') {
                $changed = $row;
            }
        }
        $this->assertNotNull($nova);
        $this->assertSame('Nova pozicija', $nova['label']);
        $this->assertStringContainsString('Aluminijumska', (string) $nova['opis_b']);

        $this->assertNotNull($samoA);
        $this->assertSame('Samo u predmeru', $samoA['label']);

        $this->assertNotNull($changed);
        $this->assertTrue($changed['opis_changed']);
        $this->assertTrue($changed['cena_diff']);
        $this->assertStringContainsString('text-danger', (string) $changed['opis_diff_html']);
    }

    public function test_price_and_isporuka_without_opis_change(): void
    {
        $svc = $this->comparer();
        $a = [[
            'opis' => 'Beton C25/30 u temeljima armirani',
            'sifra' => '3.1',
            'cena' => 85.0,
            'ukupno' => 4250.0,
            'kolicina' => 50.0,
            'isporuka' => 'franco magacin',
        ]];
        $b = [[
            'opis' => 'Beton C25/30 u temeljima armirani',
            'sifra' => '3.1',
            'cena' => 92.0,
            'ukupno' => 4600.0,
            'kolicina' => 50.0,
            'isporuka' => 'DAP gradilište',
        ]];

        $row = $svc->matchRows($a, $b)[0];
        $this->assertSame('cena_diff', $row['kind']);
        $this->assertFalse($row['opis_changed']);
        $this->assertTrue($row['cena_diff']);
        $this->assertTrue($row['isporuka_diff']);
    }

    public function test_opis_diff_marks_new_words_red(): void
    {
        $html = $this->comparer()->opisDiffHtml(
            'Granitna keramika 60x60 u kupatilu',
            'Granitna keramika 60x60 u kupatilu lepilo C2TE',
        );
        $this->assertStringContainsString('text-danger', $html);
        $this->assertStringContainsString('lepilo', $html);
    }

    public function test_pick_isporuka_from_cells_or_opis(): void
    {
        $svc = $this->comparer();
        $this->assertSame('DAP', $svc->pickIsporuka(['paritet' => 'DAP'], 'Beton'));
        $this->assertNotNull($svc->pickIsporuka([], 'Isporuka franco gradilište u roku 21 dan'));
        $this->assertNull($svc->pickIsporuka(['kolicina' => '12'], 'Običan beton u temelju'));
    }
}
