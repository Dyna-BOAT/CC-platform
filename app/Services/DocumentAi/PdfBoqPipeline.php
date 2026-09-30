<?php

namespace App\Services\DocumentAi;

/**
 * PDF fajl → Document AI → BOQ stavke.
 */
class PdfBoqPipeline
{
    public function __construct(
        private readonly DocumentAiRouter $router,
        private readonly BoqExtractor $extractor,
    ) {}

    /**
     * @return array{document: NormalizedDocument, items: list<array<string, mixed>>}
     */
    public function run(string $absolutePath, ?string $filename = null): array
    {
        // Predmer se čita kao sken: Docling accurate + force OCR, Paddle ako Docling ne uspe.
        $previous = [
            'ai.docling.table_mode' => config('ai.docling.table_mode'),
            'ai.docling.do_ocr' => config('ai.docling.do_ocr'),
            'ai.docling.force_ocr' => config('ai.docling.force_ocr'),
            'ai.offer_pdf.force_scan' => config('ai.offer_pdf.force_scan'),
        ];
        config([
            'ai.docling.table_mode' => 'accurate',
            'ai.docling.do_ocr' => true,
            'ai.docling.force_ocr' => true,
            'ai.offer_pdf.force_scan' => true,
        ]);
        try {
            $doc = $this->router->analyze($absolutePath, $filename);
        } finally {
            config($previous);
        }
        $items = $this->extractor->extract($doc);

        return [
            'document' => $doc,
            'items' => $items,
        ];
    }
}
