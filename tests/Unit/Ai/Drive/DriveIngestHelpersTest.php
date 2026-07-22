<?php

namespace Tests\Unit\Ai\Drive;

use App\Services\AI\Drive\DriveDocumentClassifier;
use App\Services\AI\Drive\DriveIngestPathFilter;
use App\Services\AI\Drive\DriveIngestTextNormalizer;
use App\Services\AI\Drive\Extractors\PlainTextExtractor;
use Tests\TestCase;

class DriveIngestHelpersTest extends TestCase
{
    public function test_path_filter_excludes_foto_and_3d_folders(): void
    {
        $filter = new DriveIngestPathFilter;
        $exclude = [
            'Fotodokumentacija',
            '3.09 3D modeli',
        ];

        $this->assertTrue($filter->isExcludedPath('4.0 Izvođenje/4.09 Fotodokumentacija/file.pdf', $exclude));
        $this->assertTrue($filter->isExcludedPath('3.0 Projektovanje/3.09 3D modeli/model.ifc', $exclude));
        $this->assertFalse($filter->isExcludedPath('1.0 Administracija/1.04 Ugovori/ugovor.pdf', $exclude));
    }

    public function test_path_filter_allows_configured_extensions(): void
    {
        $filter = new DriveIngestPathFilter;
        $allowed = ['pdf', 'docx', 'xlsx'];

        $this->assertTrue($filter->isAllowedExtension('Ugovor.pdf', $allowed));
        $this->assertTrue($filter->isAllowedExtension('Plan.XLSX', $allowed));
        $this->assertFalse($filter->isAllowedExtension('crtez.dwg', $allowed));
    }

    public function test_path_filter_allows_upload_mime_without_extension(): void
    {
        $filter = new DriveIngestPathFilter;
        $ext = ['pdf', 'docx'];
        $google = ['application/vnd.google-apps.document'];
        $mimes = ['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

        $this->assertTrue($filter->isIngestibleFile(
            'Ugovor bez ekstenzije',
            'application/pdf',
            $ext,
            $google,
            $mimes
        ));
        $this->assertTrue($filter->isIngestibleFile(
            'Dokument',
            'application/vnd.google-apps.document',
            $ext,
            $google,
            $mimes
        ));
        $this->assertFalse($filter->isIngestibleFile(
            'slika',
            'image/jpeg',
            $ext,
            $google,
            $mimes
        ));
    }

    public function test_size_limit_uses_configured_max_bytes(): void
    {
        config(['ai.drive_ingest.max_bytes' => 1000]);
        $filter = new DriveIngestPathFilter;

        $this->assertTrue($filter->isWithinSizeLimit(500));
        $this->assertFalse($filter->isWithinSizeLimit(1500));
        $this->assertTrue($filter->isWithinSizeLimit(null));
    }

    public function test_normalizer_trims_and_hashes(): void
    {
        $normalizer = new DriveIngestTextNormalizer;
        $text = $normalizer->normalize("  Prvi   red.\n\n\nDrugi red.  ", 1000);

        $this->assertStringContainsString('Prvi red.', $text);
        $this->assertSame(64, strlen($normalizer->hash($text)));
    }

    public function test_classifier_maps_reports_and_contracts(): void
    {
        $classifier = new DriveDocumentClassifier;

        $report = $classifier->classify('4.0 Izvođenje/4.08 Izveštavanje/4.08.02 Nedeljni izveštaji/izv.pdf');
        $this->assertSame('site_report', $report['document_type']);
        $this->assertSame('site_reports', $report['collection_key']);

        $contract = $classifier->classify('1.0 Administracija/1.04 Ugovori/Investitor/ugovor.pdf');
        $this->assertSame('contract', $contract['document_type']);
        $this->assertSame('contracts', $contract['collection_key']);

        $sub = $classifier->classify('1.0 Administracija/1.04 Ugovori/Podizvođači/ugovor.docx');
        $this->assertSame('contract', $sub['document_type']);
        $this->assertSame('contracts', $sub['collection_key']);
    }

    public function test_plain_text_extractor_reads_txt(): void
    {
        $path = sys_get_temp_dir().'/drive_ingest_test_'.uniqid('', true).'.txt';
        file_put_contents($path, "Linija 1\nLinija 2");

        try {
            $extractor = new PlainTextExtractor;
            $this->assertSame("Linija 1\nLinija 2", $extractor->extract($path));
        } finally {
            @unlink($path);
        }
    }
}
