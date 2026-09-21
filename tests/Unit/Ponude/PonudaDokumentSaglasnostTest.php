<?php

namespace Tests\Unit\Ponude;

use App\Models\PonudaDokument;
use Tests\TestCase;

class PonudaDokumentSaglasnostTest extends TestCase
{
    public function test_has_saglasnost_and_open_url(): void
    {
        $doc = new PonudaDokument([
            'id' => 114,
            'filename' => 'SC_BU_31032026.pdf',
            'saglasnost_google_file_id' => 'drive-file-1',
            'saglasnost_filename' => 'SC_BU_31032026_saglasnost.pdf',
        ]);

        $this->assertTrue($doc->hasSaglasnost());
        $this->assertSame('https://drive.google.com/open?id=drive-file-1', $doc->saglasnostOpenUrl());
        $this->assertStringContainsString('izvor=saglasnost', (string) $doc->saglasnostPreviewUrl());
    }

    public function test_without_saglasnost_has_no_open_url(): void
    {
        $doc = new PonudaDokument(['filename' => 'ponuda.pdf']);

        $this->assertFalse($doc->hasSaglasnost());
        $this->assertNull($doc->saglasnostOpenUrl());
    }

    public function test_saglasnost_status_filter_options(): void
    {
        $this->assertSame([
            'neodobrene' => 'Neodobrene',
            'odobrene' => 'Odobrene',
            'revidovanje' => 'Revidovanje',
            'odustali' => 'Odustali',
        ], PonudaDokument::saglasnostStatusOptions());
    }
}
