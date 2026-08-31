<?php

namespace Tests\Unit\Dinamika;

use App\Support\DinamikaImportRow;
use PHPUnit\Framework\TestCase;

class DinamikaImportRowTest extends TestCase
{
    public function test_reads_sifra_when_header_has_bom(): void
    {
        $row = DinamikaImportRow::normalize([
            "\xEF\xBB\xBFsifra_ugovaranja" => '1.0.0.',
            'wbs_kod' => '1.1',
            'sifra' => '1.1.0.',
        ]);

        $this->assertSame('1.0.0.', DinamikaImportRow::get($row, ['sifra_ugovaranja']));
        $this->assertSame('1.1.0.', DinamikaImportRow::get($row, ['sifra', 'šifra']));
        $this->assertSame('1.1', DinamikaImportRow::get($row, ['wbs_kod', 'wbs']));
    }

    public function test_reads_sifra_when_header_has_nbsp_and_spaces(): void
    {
        $row = DinamikaImportRow::normalize([
            "sifra\xc2\xa0ugovaranja" => '2.0.0.',
            'Sifra' => '2.1.0.',
        ]);

        $this->assertSame('2.0.0.', DinamikaImportRow::get($row, ['sifra_ugovaranja', 'sifra ugovaranja']));
        $this->assertSame('2.1.0.', DinamikaImportRow::get($row, ['sifra']));
    }

    public function test_blank_row_is_detected(): void
    {
        $this->assertTrue(DinamikaImportRow::isBlank(DinamikaImportRow::normalize([
            'sifra' => '',
            'sifra_ugovaranja' => '  ',
            'opis_aktivnosti' => null,
        ])));
        $this->assertFalse(DinamikaImportRow::isBlank(DinamikaImportRow::normalize([
            'sifra' => '',
            'opis_aktivnosti' => 'Geodetski radovi',
        ])));
    }
}
