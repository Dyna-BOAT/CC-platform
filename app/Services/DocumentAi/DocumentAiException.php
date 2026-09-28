<?php

namespace App\Services\DocumentAi;

use RuntimeException;

class DocumentAiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $codeKey = 'error',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function disabled(string $provider): self
    {
        return new self("Document AI „{$provider}” nije uključen.", 'disabled');
    }

    public static function emptyResult(string $provider): self
    {
        return new self("Document AI „{$provider}” nije vratio tekst/tabele.", 'empty');
    }
}
