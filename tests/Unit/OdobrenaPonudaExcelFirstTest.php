<?php

namespace Tests\Unit;

use App\Services\Finance\OdobrenaPonudaKolicinaExtractor;
use PHPUnit\Framework\TestCase;

class OdobrenaPonudaExcelFirstTest extends TestCase
{
    public function test_excel_is_ranked_before_pdf(): void
    {
        $sorted = OdobrenaPonudaKolicinaExtractor::sortCandidatesExcelFirst([
            ['filename' => 'Ponuda sken.pdf', 'google_file_id' => '1', 'local_filename' => null, 'label' => 'pdf', 'id' => 1, 'mime' => null],
            ['filename' => 'Predmer radova.xlsx', 'google_file_id' => '2', 'local_filename' => null, 'label' => 'xlsx', 'id' => 2, 'mime' => null],
            ['filename' => 'Rekapitulacija.xlsx', 'google_file_id' => '3', 'local_filename' => null, 'label' => 'rekap', 'id' => 3, 'mime' => null],
        ]);

        $this->assertSame('Predmer radova.xlsx', $sorted[0]['filename']);
        $this->assertSame('excel', OdobrenaPonudaKolicinaExtractor::filenameKind($sorted[0]['filename']));
        $this->assertSame('Ponuda sken.pdf', $sorted[array_key_last($sorted)]['filename']);
    }

    public function test_predmer_in_name_without_extension_counts_as_excel(): void
    {
        $this->assertSame('excel', OdobrenaPonudaKolicinaExtractor::filenameKind('Predmer_kooperant'));
        $this->assertGreaterThan(
            OdobrenaPonudaKolicinaExtractor::filenamePriority('ugovor.pdf'),
            OdobrenaPonudaKolicinaExtractor::filenamePriority('Predmer_kooperant')
        );
    }

    public function test_drive_excel_mime_beats_stale_pdf_filename(): void
    {
        $sorted = OdobrenaPonudaKolicinaExtractor::sortCandidatesExcelFirst([
            [
                'filename' => 'stara-ponuda.pdf',
                'google_file_id' => 'old',
                'local_filename' => null,
                'label' => 'stale',
                'id' => 10,
                'mime' => 'application/pdf',
            ],
            [
                'filename' => 'stara-ponuda.pdf',
                'google_file_id' => 'new',
                'local_filename' => null,
                'label' => 'replaced',
                'id' => 11,
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        ]);

        $this->assertSame('excel', OdobrenaPonudaKolicinaExtractor::candidateKind($sorted[0]));
        $this->assertSame('new', $sorted[0]['google_file_id']);
    }

    public function test_extract_exception_carries_reason_and_ponuda(): void
    {
        $ponuda = ['filename' => 'sken.pdf', 'kind' => 'pdf', 'url' => 'https://drive.google.com/file/d/x/view', 'google_file_id' => 'x'];
        $e = new \App\Services\Finance\OdobrenaPonudaExtractException(
            'Odobrena ponuda nije Excel.',
            'not_excel',
            $ponuda
        );

        $this->assertSame('not_excel', $e->reason);
        $this->assertSame('sken.pdf', $e->ponuda['filename']);
        $this->assertSame('Odobrena ponuda nije Excel.', $e->getMessage());
    }
}
