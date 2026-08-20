<?php

namespace Tests\Unit\Ponude;

use App\Models\User;
use App\Services\Ponude\DocumentSignatureStamper;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DocumentSignatureStamperTest extends TestCase
{
    public function test_stamps_start_and_end_of_spreadsheet(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('faksimili/1/potpis.png', $png);

        $user = new User([
            'name' => 'Test Direktor',
            'signature_titula' => 'Direktor',
            'faksimil_path' => 'faksimili/1/potpis.png',
            'signature_show_signed' => true,
            'signature_show_date' => true,
            'signature_show_name' => true,
            'signature_default_position' => 'start_end',
            'signature_width' => 160,
        ]);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'Ponuda');
        $tmp = tempnam(sys_get_temp_dir(), 'sigxls_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);
        $binary = (string) file_get_contents($tmp);
        @unlink($tmp);

        $stamped = (new DocumentSignatureStamper())->stampSpreadsheetContents($binary, 'xlsx', $user);
        $this->assertNotSame('', $stamped);

        $out = tempnam(sys_get_temp_dir(), 'sigout_').'.xlsx';
        file_put_contents($out, $stamped);
        $loaded = IOFactory::load($out);
        @unlink($out);

        $this->assertGreaterThan(0, $loaded->getActiveSheet()->getDrawingCollection()->count());
        $this->assertSame('Potpisano', $loaded->getActiveSheet()->getCell('A1')->getValue());
    }
}
