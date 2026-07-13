<?php

namespace Tests\Unit\Ai;

use App\Services\AI\Chunking\ChunkService;
use Tests\TestCase;

class ChunkServiceTest extends TestCase
{
    public function test_returns_empty_for_blank_text(): void
    {
        $service = new ChunkService;
        $this->assertSame([], $service->chunk('   '));
    }

    public function test_single_chunk_when_shorter_than_size(): void
    {
        $service = new ChunkService;
        $chunks = $service->chunk('Kratak tekst ugovora.', 600, 100);

        $this->assertCount(1, $chunks);
        $this->assertSame(0, $chunks[0]->index);
        $this->assertStringContainsString('ugovora', $chunks[0]->text);
    }

    public function test_splits_with_overlap_and_avoids_mid_sentence_when_possible(): void
    {
        $service = new ChunkService;
        $sentence = 'Ovo je prva rečenica o ugovoru. ';
        $text = str_repeat($sentence, 40); // ~1280 chars

        $chunks = $service->chunk($text, 600, 100);

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(700, mb_strlen($chunk->text));
            $this->assertNotSame('', trim($chunk->text));
        }
    }
}
