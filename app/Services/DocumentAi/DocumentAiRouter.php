<?php

namespace App\Services\DocumentAi;

use Illuminate\Support\Facades\Log;

class DocumentAiRouter
{
    /** @param  list<DocumentAiProvider>  $providers */
    public function __construct(
        private readonly array $providers,
    ) {}

    /**
     * Waterfall po config redosledu; native_ocr uvek na kraju kao fallback.
     *
     * @throws DocumentAiException
     */
    public function analyze(string $absolutePath, ?string $filename = null): NormalizedDocument
    {
        $order = config('ai.offer_pdf.document_ai.providers', ['docling', 'pp_structure', 'native_ocr']);
        if (! is_array($order) || $order === []) {
            $order = ['docling', 'native_ocr'];
        }

        $byName = [];
        foreach ($this->providers as $provider) {
            $byName[$provider->name()] = $provider;
        }

        $errors = [];
        foreach ($order as $name) {
            $name = (string) $name;
            $provider = $byName[$name] ?? null;
            if (! $provider || ! $provider->enabled()) {
                continue;
            }
            try {
                $doc = $provider->analyze($absolutePath, $filename);
                if ($doc->hasContent()) {
                    return $doc;
                }
            } catch (DocumentAiException $e) {
                $errors[] = $provider->name().': '.$e->getMessage();
                Log::info('Document AI provider failed', [
                    'provider' => $provider->name(),
                    'error' => $e->getMessage(),
                ]);
            } catch (\Throwable $e) {
                $errors[] = $provider->name().': '.$e->getMessage();
                Log::warning('Document AI provider error', [
                    'provider' => $provider->name(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        throw new DocumentAiException(
            'Document AI nije dostupan na serveru (Docling / PaddleOCR). '
            .'Pokreni Docling: docker compose --profile docling up -d docling '
            .'i u .env stavi DOCLING_BASE_URL=http://docling:5001 (ako je Laravel u Dockeru) '
            .'ili http://127.0.0.1:5001 (ako PHP radi na hostu).'
            .($errors !== [] ? ' Detalj: '.mb_substr(implode(' | ', array_slice($errors, 0, 2)), 0, 280) : ''),
            'all_failed'
        );
    }
}
