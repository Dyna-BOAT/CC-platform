<?php

namespace App\Services\AI\Drive\Extractors;

class PdfTextExtractor
{
    public function supports(string $extension): bool
    {
        return strtolower($extension) === 'pdf';
    }

    public function extract(string $path): string
    {
        if (! class_exists(\Smalot\PdfParser\Parser::class)) {
            throw new \RuntimeException('PDF parser nije instaliran. Pokreni: composer require smalot/pdfparser');
        }

        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($path);

        return trim($pdf->getText());
    }
}
