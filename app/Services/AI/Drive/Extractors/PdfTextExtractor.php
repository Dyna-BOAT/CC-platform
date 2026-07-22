<?php

namespace App\Services\AI\Drive\Extractors;

use Illuminate\Support\Facades\Log;
use Throwable;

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

        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($path);

            return trim($pdf->getText());
        } catch (Throwable $e) {
            // Neispravan PDF, enkripcija, sken bez tekst sloja ("Missing catalog"), itd.
            Log::warning('Drive ingest: PDF tekst nije izvučen', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }
}
