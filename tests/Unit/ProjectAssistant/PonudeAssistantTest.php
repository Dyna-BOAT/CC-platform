<?php

namespace Tests\Unit\ProjectAssistant;

use App\Services\ProjectAssistant\KategorijaRadovaFromQuestionResolver;
use App\Services\ProjectAssistant\ProjectAssistantQuestionRouter;
use PHPUnit\Framework\TestCase;

class PonudeAssistantTest extends TestCase
{
    public function test_router_classifies_betonski_kooperanti_as_kooperant_ponude(): void
    {
        $router = new ProjectAssistantQuestionRouter();
        $route = $router->classify('Koji kooperanti su nam najpovoljniji za betonske radove?');

        $this->assertSame('kooperant_ponude', $route['type']);
        $this->assertFalse($route['composite']);
    }

    public function test_router_classifies_problem_with_engagement_as_problemi(): void
    {
        $router = new ProjectAssistantQuestionRouter();
        $route = $router->classify('Imamo problem sa betonom — koga smo angažovali?');

        $this->assertSame('problemi', $route['type']);
    }

    public function test_router_classifies_briefing_question(): void
    {
        $router = new ProjectAssistantQuestionRouter();
        $route = $router->classify('Kako stoji projekat?');

        $this->assertSame('briefing', $route['type']);
    }

    public function test_keyword_extractor_finds_beton_from_betonski_radovi(): void
    {
        $resolver = new KategorijaRadovaFromQuestionResolver();
        $keywords = $resolver->extractKeywords('betonski radovi');

        $this->assertContains('betonski', $keywords);
    }

    public function test_keyword_extractor_strips_stop_words_from_ponude_question(): void
    {
        $resolver = new KategorijaRadovaFromQuestionResolver();
        $keywords = $resolver->extractKeywords('Koji kooperanti su nam najpovoljniji za betonske radove?');

        $this->assertContains('betonske', $keywords);
        $this->assertNotContains('kooperanti', $keywords);
        $this->assertNotContains('najpovoljniji', $keywords);
    }
}
