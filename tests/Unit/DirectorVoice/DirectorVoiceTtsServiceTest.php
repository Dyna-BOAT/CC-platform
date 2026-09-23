<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\DirectorVoice\DirectorVoiceTtsService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DirectorVoiceTtsServiceTest extends TestCase
{
    public function test_synthesizes_serbian_audio_from_google(): void
    {
        Http::fake([
            'translate.google.com/*' => Http::response(str_repeat('ID3audio', 40), 200, [
                'Content-Type' => 'audio/mpeg',
            ]),
        ]);

        $audio = (new DirectorVoiceTtsService())->synthesize('Pročitaj ponudu.');

        $this->assertSame('audio/mpeg', $audio['mime']);
        $this->assertNotSame('', $audio['contents']);
    }
}
