<?php

namespace App\Services\AI\Drive;

class DriveIngestTextNormalizer
{
    public function normalize(string $text, ?int $maxChars = null): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        $text = trim($text);

        $maxChars ??= (int) config('ai.drive_ingest.max_content_chars', 2_000_000);
        if ($maxChars > 0 && mb_strlen($text) > $maxChars) {
            $text = mb_substr($text, 0, $maxChars)."\n\n[... sadržaj skraćen ...]";
        }

        return $text;
    }

    public function hash(string $text): string
    {
        return hash('sha256', $text);
    }
}
