<?php

namespace App\Services\AI\Drive\Extractors;

class PlainTextExtractor
{
    public function supports(string $extension): bool
    {
        return in_array(strtolower($extension), ['txt', 'rtf'], true);
    }

    public function extract(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('Tekstualni fajl nije moguće pročitati.');
        }

        if ($ext === 'rtf') {
            return $this->stripRtf($raw);
        }

        return trim($raw);
    }

    private function stripRtf(string $raw): string
    {
        $text = preg_replace('/\{\\\\\*\\\\[^}]+\}/', '', $raw) ?? $raw;
        $text = preg_replace('/\{[^}]*\}/', '', $text) ?? $text;
        $text = preg_replace('/\\\\[a-z]+\d* ?/i', '', $text) ?? $text;
        $text = str_replace(['\\', '{', '}'], '', $text);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
