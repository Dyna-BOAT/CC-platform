<?php

namespace App\Services\DirectorVoice;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Services\AI\Docling\DoclingClient;
use App\Services\AI\Drive\Extractors\PdfTextExtractor;
use Illuminate\Support\Facades\Log;

class PonudaPdfReader
{
    public const SPEAK_LIMIT = 3500;

    public const DISPLAY_LIMIT = 16000;

    public function __construct(
        private readonly PonudaDocumentFileResolver $files,
        private readonly DoclingClient $docling,
        private readonly PdfTextExtractor $extractor,
        private readonly OfferSpeechText $speechText,
    ) {}

    /**
     * @return array{ok: bool, answer: string, speak: string, filename: ?string, text: string, source: ?string}
     */
    public function read(ListaPonuda $ponuda): array
    {
        $document = $this->preferredDocument($ponuda);
        if (! $document) {
            return $this->fail('Ova ponuda nema priložen dokument.', null);
        }

        $filename = (string) ($document->filename ?: 'dokument');
        $ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext !== '' && $ext !== 'pdf') {
            return $this->fail(
                'Prvi dokument nije PDF, nego '.$filename.'. Obično se čita PDF ponuda.',
                $filename,
                'Prvi dokument nije PDF, nego '.$filename.'.'
            );
        }

        $resolved = null;
        try {
            $resolved = $this->files->resolveToLocalFile($document);
            $extracted = $this->extractText($resolved['path'], $filename);
            $text = trim($extracted['text']);
            $source = $extracted['source'];
        } catch (\Throwable $e) {
            return $this->fail(
                'Ne mogu da otvorim dokument '.$filename.': '.$e->getMessage(),
                $filename,
                'Ne mogu da otvorim PDF ponude.'
            );
        } finally {
            if ($resolved && ($resolved['cleanup'] ?? false) && is_file($resolved['path'])) {
                @unlink($resolved['path']);
            }
        }

        if ($text === '') {
            return $this->fail(
                'PDF '.$filename.' je verovatno sken. Docling nije izvukao tekst.',
                $filename,
                'PDF je skeniran i nema izvučen tekst.'
            );
        }

        $display = $this->limit($text, self::DISPLAY_LIMIT);
        $speakBody = $this->limit($this->speechText->forSpeech($text), self::SPEAK_LIMIT);
        $header = $this->header($ponuda, $filename);

        return [
            'ok' => true,
            'answer' => $header."\n\n".$display,
            'speak' => $header.'. '.$speakBody.($this->isTruncated($text, self::SPEAK_LIMIT) ? ' Pun tekst je na ekranu.' : ''),
            'filename' => $filename,
            'text' => $display,
            'source' => $source,
        ];
    }

    /**
     * @return array{text: string, source: string}
     */
    private function extractText(string $path, string $filename): array
    {
        $minChars = (int) config('ai.docling.min_chars', 80);

        if ($this->docling->enabled()) {
            try {
                $converted = $this->docling->convertFile($path, $filename);
                $text = trim($converted['text'] !== '' ? $converted['text'] : $converted['markdown']);
                if (mb_strlen($text) >= $minChars) {
                    return ['text' => $text, 'source' => 'docling'];
                }
            } catch (\Throwable $e) {
                Log::warning('Docling čitanje ponude nije uspelo, prelazim na rezervu', [
                    'file' => $filename,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $text = trim($this->extractor->extractNativeOnly($path));
        if (mb_strlen($text) >= $minChars) {
            return ['text' => $text, 'source' => 'native'];
        }

        $ocr = trim($this->extractor->extract($path));

        return ['text' => $ocr !== '' ? $ocr : $text, 'source' => 'ocr'];
    }

    /**
     * @return array{ok: bool, answer: string, speak: string, filename: ?string, text: string, source: ?string}
     */
    private function fail(string $answer, ?string $filename, ?string $speak = null): array
    {
        return [
            'ok' => false,
            'answer' => $answer,
            'speak' => $speak ?? $answer,
            'filename' => $filename,
            'text' => '',
            'source' => null,
        ];
    }

    private function preferredDocument(ListaPonuda $ponuda): ?PonudaDokument
    {
        $docs = $ponuda->relationLoaded('documents')
            ? $ponuda->documents
            : $ponuda->documents()->orderBy('id')->get();

        if ($docs->isEmpty()) {
            return null;
        }

        $pdf = $docs->first(function (PonudaDokument $doc) {
            return str_ends_with(mb_strtolower((string) $doc->filename), '.pdf');
        });

        return $pdf ?: $docs->first();
    }

    private function header(ListaPonuda $ponuda, string $filename): string
    {
        $partner = $ponuda->poslovniPartner?->naziv
            ?: (string) ($ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: 'ponuđač');
        $datum = $ponuda->datum_ponude?->format('d.m.Y');

        return 'Čitam ponudu: '.$partner.($datum ? ', '.$datum : '').'. Fajl '.$filename;
    }

    private function limit(string $text, int $max): string
    {
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $max)).'…';
    }

    private function isTruncated(string $text, int $max): bool
    {
        return mb_strlen($text) > $max;
    }
}
