<?php

namespace App\Services\AI\Ocr;

use RuntimeException;

/**
 * Greška vezana konkretno za PaddleOCR servis (isključen, nedostupan, HTTP, prazan OCR).
 */
class PaddleOcrException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'unknown',
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            str_starts_with($message, 'PaddleOCR:') ? $message : ('PaddleOCR: '.$message),
            0,
            $previous
        );
    }

    public static function disabled(): self
    {
        $base = rtrim((string) config('ai.paddleocr.base_url', ''), '/');

        return new self(
            'nije uključen (PADDLEOCR_ENABLED=false ili nema PADDLEOCR_BASE_URL). '
            .'Uključi u .env i pokreni paddleocr-api na tvom računaru (:8092)'
            .($base !== '' ? " — očekivani URL: {$base}" : ''),
            'disabled'
        );
    }

    public static function unreachable(string $base, \Throwable $previous): self
    {
        return new self(
            "ne odgovara na {$base}. Pokreni na PC-u: "
            .'cd ~/paddleocr-api && source venv/bin/activate && uvicorn main:app --host 0.0.0.0 --port 8092. '
            .'U server .env: PADDLEOCR_BASE_URL mora da vidi tvoj PC (IP ili Cloudflare tunnel, kao Ollama/Whisper). '
            .'Detalj: '.$previous->getMessage(),
            'unreachable',
            $previous
        );
    }

    public static function httpFailed(int $status, string $body): self
    {
        if ($status === 503) {
            return self::busy();
        }

        return new self(
            "HTTP {$status} — ".mb_substr($body, 0, 300),
            'http'
        );
    }

    public static function busy(): self
    {
        return new self(
            'servis je trenutno zauzet drugim OCR zahtevom; obrada će automatski biti ponovljena.',
            'busy'
        );
    }

    public static function emptyResult(): self
    {
        return new self(
            'servis je odgovorio, ali nije pročitao tekst sa PDF-a (prazan OCR). '
            .'Proveri da PDF nije prazan/oštećen i da paddleocr-api radi (php artisan paddleocr:test).',
            'empty'
        );
    }
}
