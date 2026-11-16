<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerWorkbookPriceMask;
use App\Support\PredmerCommercialAccess;
use App\Support\TenderIzvodjenjeDocs;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PredmerCommercialAccessTest extends TestCase
{
    public function test_price_viewers_are_directors_technical_prep_and_admins(): void
    {
        $roles = PredmerCommercialAccess::priceViewerRoles();

        foreach ([
            'admin',
            'superadmin',
            'Direktor',
            'Izvršni direktor',
            'Operativni direktor',
            'Tehnički direktor',
            'Rukovodilac službe tehničke pripreme',
            'Referent tehničke pripreme',
        ] as $role) {
            $this->assertContains($role, $roles);
        }

        $this->assertNotContains('Rukovodilac sektora za MEP', $roles);
        $this->assertNotContains('Koordinator radova za HVAC', $roles);
        $this->assertNotContains('Koordinator projekta', $roles);
    }

    public function test_prepare_prices_include_plan_analiza_but_not_coordinator(): void
    {
        $roles = PredmerCommercialAccess::preparePriceRoles();

        $this->assertContains('admin', $roles);
        $this->assertContains('superadmin', $roles);
        $this->assertContains('Direktor', $roles);
        $this->assertContains('Plan i analiza', $roles);
        $this->assertContains('Rukovodilac službe tehničke pripreme', $roles);
        $this->assertContains('Referent tehničke pripreme', $roles);
        $this->assertNotContains('Koordinator projekta', $roles);
    }

    public function test_workbook_mask_clears_unit_price_and_total(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['R.br', 'Opis', 'JM', 'Količina', 'Jedinična cena', 'Ukupno'],
            [1, 'Kanal', 'm', 10, 25.5, 255],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'pmask');
        $xlsx = $path.'.xlsx';
        @unlink($path);
        (new Xlsx($spreadsheet))->save($xlsx);
        $spreadsheet->disconnectWorksheets();

        (new PredmerWorkbookPriceMask)->maskWorkbook($xlsx);

        $loaded = \PhpOffice\PhpSpreadsheet\IOFactory::load($xlsx);
        $out = $loaded->getActiveSheet();
        $this->assertSame(10, $out->getCell('D2')->getValue());
        $this->assertNull($out->getCell('E2')->getValue());
        $this->assertNull($out->getCell('F2')->getValue());
        $loaded->disconnectWorksheets();
        @unlink($xlsx);
    }

    public function test_final_offer_folder_is_not_markable_for_execution(): void
    {
        $prefix = 'Tenderi/Hotel/Tenderske Ponude/Ponuda_3';

        $this->assertTrue(TenderIzvodjenjeDocs::isInsideFinalOffer($prefix, $prefix));
        $this->assertTrue(TenderIzvodjenjeDocs::isInsideFinalOffer($prefix.'/predmer.xlsx', $prefix));
        $this->assertFalse(TenderIzvodjenjeDocs::isInsideFinalOffer('Tenderi/Hotel/Arhitektura/predmer.xlsx', $prefix));
    }
}
