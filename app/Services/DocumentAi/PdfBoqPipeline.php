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
        $doc = $this->router->analyze($absolutePath, $filename);
        $items = $this->extractor->extract($doc);

        return [
            'document' => $doc,
            'items' => $items,
        ];
    }
}
