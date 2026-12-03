<?php

namespace Tests\Unit;

use App\Models\OfferComparisonLineValue;
use App\Services\OfferComparison\OfferComparisonDiffPresenter;
use App\Services\OfferComparison\OfferPdfItemsParser;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Services\Tender\TenderDokumentacijaPositionComparer;
use App\Support\PredmerHeaderColumns;
use PHPUnit\Framework\TestCase;

class OfferComparisonDiffPresenterTest extends TestCase
{
    private function presenter(): OfferComparisonDiffPresenter
    {
        $comparer = new TenderDokumentacijaPositionComparer(
            $this->createMock(PredmerExcelReader::class),
            $this->createMock(PredmerRowNormalizer::class),
            $this->createMock(OfferPdfItemsParser::class),
        );

        return new OfferComparisonDiffPresenter($comparer);
    }

    public function test_opis_change_marks_red_diff_separately_from_price(): void
    {
        $flags = $this->presenter()->classifyPair(
            'Granitna keramika 60x60 u kupatilu',
            'Granitna keramika 60x60 u kupatilu, lepilo C2TE',
            18.0,
            22.0,
            180.0,
            220.0,
            10.0,
            10.0,
            'franco magacin',
            'franco magacin',
        );

        $this->assertTrue($flags['opis_changed']);
        $this->assertTrue($flags['cena_diff']);
        $this->assertFalse($flags['isporuka_diff']);
        $this->assertFalse($flags['added']);
        $this->assertStringContainsString('text-danger', (string) $flags['opis_html']);
        $this->assertStringContainsString('lepilo', (string) $flags['opis_html']);
    }

    public function test_new_position_is_unique_not_opis_change(): void
    {
        $flags = $this->presenter()->classifyPair(
            null,
            'Aluminijumska fasada sa termo prekidom',
            null,
            40.0,
            null,
            160.0,
            null,
            4.0,
            null,
            null,
            OfferComparisonLineValue::STATUS_ADDED,
            false,
        );

        $this->assertTrue($flags['added']);
        $this->assertFalse($flags['opis_changed']);
        $this->assertFalse($flags['cena_diff']);
        $this->assertStringContainsString('Aluminijumska', (string) $flags['opis_html']);
        $this->assertStringContainsString('text-success', (string) $flags['opis_html']);
    }

    public function test_price_and_isporuka_without_opis_change(): void
    {
        $flags = $this->presenter()->classifyPair(
            'Beton C25/30 u temeljima armirani',
            'Beton C25/30 u temeljima armirani',
            85.0,
            92.0,
            4250.0,
            4600.0,
            50.0,
            50.0,
            'franco magacin',
            'DAP gradilište',
        );

        $this->assertFalse($flags['opis_changed']);
        $this->assertTrue($flags['cena_diff']);
        $this->assertTrue($flags['isporuka_diff']);
        $this->assertFalse($flags['added']);
    }

    public function test_missing_predmer_position(): void
    {
        $flags = $this->presenter()->classifyPair(
            'Beton C25/30',
            null,
            85.0,
            null,
            4250.0,
            null,
            50.0,
            null,
            'franco magacin',
            null,
            OfferComparisonLineValue::STATUS_MISSING,
        );

        $this->assertTrue($flags['missing']);
        $this->assertFalse($flags['opis_changed']);
        $this->assertFalse($flags['cena_diff']);
    }

    public function test_excel_cells_match_by_header_name_and_compare_normalized_values(): void
    {
        $headers = ['Opis radova', 'Jedinica mere', 'Količina'];

        $this->assertSame(1, PredmerHeaderColumns::matchingHeaderIndex(
            ['opis radova', 'Količina', 'Jedinica mere'],
            $headers[2]
        ));
        $this->assertFalse(PredmerHeaderColumns::cellValuesDiffer('10,00', 10));
        $this->assertTrue(PredmerHeaderColumns::cellValuesDiffer('10,00', 11));
        $this->assertTrue(PredmerHeaderColumns::cellValuesDiffer('m2', 'm3'));
        $this->assertNull(PredmerHeaderColumns::matchingHeaderIndex(['Količina'], 'Jedinica mere'));
    }

    public function test_cena_per_jm_header_is_a_price_column_not_a_unit_column(): void
    {
        $columns = PredmerHeaderColumns::fromOpis(['Opis', 'J.m.', 'Količina', 'Cena/j.m.']);

        $this->assertSame(
            ['opis', 'jm', 'kolicina', 'cena'],
            array_column($columns, 'kind')
        );
        $this->assertSame('cena', PredmerHeaderColumns::field('Cena/j.m.'));
    }
}
