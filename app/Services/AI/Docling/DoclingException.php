<?php

namespace App\Services\AI\Docling;

use RuntimeException;

class DoclingException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'unknown',
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            str_starts_with($message, 'Docling:') ? $message : ('Docling: '.$message),
            0,
            $previous
        );
    }

    public static function disabled(): self
    {
        $base = rtrim((string) config('ai.docling.base_url', ''), '/');

        return new self(
            'nije uključen (DOCLING_ENABLED=false ili nema DOCLING_BASE_URL). '
            .'Pokreni docling-serve i stavi URL u .env'
            .($base !== '' ? " — očekivani URL: {$base}" : ''),
            'disabled'
        );
    }

    public static function unreachable(string $base, \Throwable $previous): self
    {
        return new self(
            "ne odgovara na {$base}. Pokreni: docker compose --profile docling up -d docling "
            .'ili `docling-serve run --host 0.0.0.0 --port 5001`. '
            .'Detalj: '.$previous->getMessage(),
            'unreachable',
            $previous
        );
    }

    public static function httpFailed(int $status, string $body): self
    {
        return new self(
            "HTTP {$status} — ".mb_substr($body, 0, 300),
            'http'
        );
    }

    public static function emptyResult(): self
    {
        return new self(
            'servis je odgovorio, ali nije izvukao tekst iz PDF-a.',
            'empty'
        );
    }
}
