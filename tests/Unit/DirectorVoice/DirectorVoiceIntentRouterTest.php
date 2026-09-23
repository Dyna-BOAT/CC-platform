<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\DirectorVoice\DirectorVoiceIntentRouter;
use PHPUnit\Framework\TestCase;

class DirectorVoiceIntentRouterTest extends TestCase
{
    public function test_lists_processed_material_offers_oldest_first(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('daj mi sve obradjene ponude za matrijale od najstarijeg datuma ka najnovijim');

        $this->assertSame('list_materijal', $route['type']);
    }

    public function test_reads_first_offer(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('procitaj mi prvu ponudu obicno je pdf');

        $this->assertSame('read_offer', $route['type']);
        $this->assertSame(1, $route['index']);
    }

    public function test_reads_second_offer_by_ordinal(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('pročitaj drugu ponudu');

        $this->assertSame('read_offer', $route['type']);
        $this->assertSame(2, $route['index']);
    }

    public function test_unknown_phrase_is_help(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('kakvo je vreme');

        $this->assertSame('help', $route['type']);
    }
}
