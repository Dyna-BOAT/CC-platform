<?php

namespace App\Services\AI\Chunking;

use App\Services\AI\DTO\DocumentChunk;

class ChunkService
{
    /**
     * @return list<DocumentChunk>
     */
    public function chunk(string $text, ?int $size = null, ?int $overlap = null): array
    {
        $clean = $this->cleanText($text);
        if ($clean === '') {
            return [];
        }

        $size = $size ?? (int) config('ai.chunking.size', 600);
        $overlap = $overlap ?? (int) config('ai.chunking.overlap', 100);
        $overlap = min($overlap, max(0, $size - 1));

        if (mb_strlen($clean) <= $size) {
            return [
                new DocumentChunk(0, $clean, 0, mb_strlen($clean)),
            ];
        }

        $chunks = [];
        $offset = 0;
        $index = 0;
        $length = mb_strlen($clean);

        while ($offset < $length) {
            $end = min($offset + $size, $length);

            if ($end < $length) {
                $window = mb_substr($clean, $offset, $end - $offset);
                $breakAt = $this->findSentenceBreak($window);
                if ($breakAt !== null && $breakAt > (int) ($size * 0.4)) {
                    $end = $offset + $breakAt;
                }
            }

            $slice = trim(mb_substr($clean, $offset, $end - $offset));
            if ($slice !== '') {
                $chunks[] = new DocumentChunk(
                    $index,
                    $slice,
                    $offset,
                    $end
                );
                $index++;
            }

            if ($end >= $length) {
                break;
            }

            $next = $end - $overlap;
            if ($next <= $offset) {
                $next = $end;
            }
            $offset = $next;
        }

        return $chunks;
    }

    public function cleanText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function findSentenceBreak(string $window): ?int
    {
        $candidates = [];
        $patterns = ['/[.!?](?:\s|$)/u', '/\n/u'];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $window, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $match) {
                    // Convert byte offset to char offset for mb_* consistency
                    $bytePos = $match[1] + strlen($match[0]);
                    $charPos = mb_strlen(substr($window, 0, $bytePos));
                    $candidates[] = $charPos;
                }
            }
        }

        if ($candidates === []) {
            // fallback: last space
            $space = mb_strrpos($window, ' ');
            return $space !== false ? $space + 1 : null;
        }

        return max($candidates);
    }
}
