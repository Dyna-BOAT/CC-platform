<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerPlaybookContext;
use Tests\TestCase;

class PredmerPlaybookContextTest extends TestCase
{
    public function test_returns_enterijer_playbook_for_enterijer_sheet(): void
    {
        $ctx = new PredmerPlaybookContext;
        $text = $ctx->contextForBatch([
            [
                'source_sheet' => 'ENTERIJER',
                'grupa_radova' => 'Opremanje objekta',
                'opis_aktivnosti' => 'GRANITNA KERAMIKA dim 60x60',
            ],
        ]);

        $this->assertStringContainsString('Playbook', $text);
        $this->assertStringContainsString('7.1', $text);
    }
}
