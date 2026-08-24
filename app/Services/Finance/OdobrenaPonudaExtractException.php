<?php

namespace App\Services\Finance;

use RuntimeException;
use Throwable;

/**
 * Uvoz predmera iz odobrene ponude nije uspeo (nema fajla / nije Excel / oštećen / prazan).
 */
class OdobrenaPonudaExtractException extends RuntimeException
{
    /**
     * @param  'missing'|'not_excel'|'corrupt'|'empty'  $reason
     * @param  array{filename: ?string, kind: ?string, url: ?string, google_file_id: ?string}|null  $ponuda
     */
    public function __construct(
        string $message,
        public readonly string $reason,
        public readonly ?array $ponuda = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
