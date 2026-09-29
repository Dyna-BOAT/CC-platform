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
        // Za predmer tabele preferiraj accurate (Docling); vrati na staro posle.
        $prevTableMode = config('ai.docling.table_mode');
        config(['ai.docling.table_mode' => 'accurate']);
        try {
            $doc = $this->router->analyze($absolutePath, $filename);
        } finally {
            config(['ai.docling.table_mode' => $prevTableMode]);
        }
        $items = $this->extractor->extract($doc);

        return [
            'document' => $doc,
            'items' => $items,
        ];
    }
}
