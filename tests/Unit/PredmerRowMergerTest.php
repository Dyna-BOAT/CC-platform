<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerRowMerger;
use App\Services\Predmer\PredmerRowSorter;
use Tests\TestCase;

class PredmerRowMergerTest extends TestCase
{
    private function baseRow(array $overrides = []): array
    {
        return array_merge([
            'source_file' => 'predmer.xlsx',
            'source_sheet' => 'ENTERIJER',
            'source_row' => 1,
            'row_type' => 'stavka',
            'opis_aktivnosti' => '',
            'sifra' => null,
            'redni_broj_pozicije' => null,
        ], $overrides);
    }

    public function test_merges_same_sifra_with_dimension_line(): void
    {
        $merger = new PredmerRowMerger;
        $rows = [
            $this->baseRow([
                'source_row' => 10,
                'sifra' => '7.1',
                'redni_broj_pozicije' => '7.1',
                'opis_aktivnosti' => 'GRANITNA KERAMIKA ARGENTA BASALTO 60x60',
                'jedinica_mere' => 'kutija',
                'kolicina' => 1,
            ]),
            $this->baseRow([
                'source_row' => 11,
                'sifra' => '7.1',
                'redni_broj_pozicije' => '7.1',
                'opis_aktivnosti' => 'dim 60x60 cm',
                'jedinica_mere' => 'kom',
                'kolicina' => 29,
            ]),
        ];

        $out = $merger->merge($rows);

        $this->assertCount(1, $out);
        $this->assertStringContainsString('GRANITNA KERAMIKA', $out[0]['opis_aktivnosti']);
        $this->assertStringContainsString('dim 60x60 cm', $out[0]['opis_aktivnosti']);
        $this->assertSame('kom', $out[0]['jedinica_mere']);
        $this->assertSame(29.0, (float) $out[0]['kolicina']);
    }

    public function test_merges_color_continuation_without_poz(): void
    {
        $merger = new PredmerRowMerger;
        $rows = [
            $this->baseRow([
                'source_row' => 20,
                'sifra' => '1.1',
                'redni_broj_pozicije' => '1.1',
                'opis_aktivnosti' => 'Pregrada zenski toalet Ontario OAK',
                'jedinica_mere' => 'kom',
                'kolicina' => 1,
            ]),
            $this->baseRow([
                'source_row' => 21,
                'opis_aktivnosti' => 'Boja RAL 7030 mat',
                'jedinica_mere' => 'JM',
                'kolicina' => 0,
            ]),
        ];

        $out = $merger->merge($rows);

        $this->assertCount(1, $out);
        $this->assertStringContainsString('Boja RAL 7030 mat', $out[0]['opis_aktivnosti']);
        $this->assertSame(1.0, (float) $out[0]['kolicina']);
    }

    public function test_integer_subheader_with_colon_becomes_grupa(): void
    {
        $merger = new PredmerRowMerger;
        $rows = [
            $this->baseRow([
                'source_row' => 30,
                'sifra' => '7',
                'redni_broj_pozicije' => '7',
                'opis_aktivnosti' => 'Nabavka i predaja rezervnih keramičkih pločica:',
                'kolicina' => 0,
            ]),
            $this->baseRow([
                'source_row' => 31,
                'sifra' => '7.1',
                'redni_broj_pozicije' => '7.1',
                'opis_aktivnosti' => 'GRANITNA KERAMIKA',
                'jedinica_mere' => 'kom',
                'kolicina' => 29,
            ]),
        ];

        $out = $merger->merge($rows);

        $this->assertCount(2, $out);
        $this->assertSame('grupa', $out[0]['row_type']);
        $this->assertSame('stavka', $out[1]['row_type']);
    }

    public function test_sorter_keeps_sheets_separate(): void
    {
        $sorter = new PredmerRowSorter;
        $rows = [
            $this->baseRow(['source_sheet' => 'KROV', 'sifra' => '1', 'source_row' => 5]),
            $this->baseRow(['source_sheet' => 'ENTERIJER', 'sifra' => '1', 'source_row' => 3]),
            $this->baseRow(['source_sheet' => 'ENTERIJER', 'sifra' => '2', 'source_row' => 4]),
        ];

        $out = $sorter->sort($rows);

        $this->assertSame('ENTERIJER', $out[0]['source_sheet']);
        $this->assertSame('ENTERIJER', $out[1]['source_sheet']);
        $this->assertSame('KROV', $out[2]['source_sheet']);
    }
}
