<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\DirectorVoice\DirectorVoiceIntentRouter;
use PHPUnit\Framework\TestCase;

class DirectorVoiceIntentRouterTest extends TestCase
{
    public function test_lists_processed_material_offers_oldest_first(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('daj mi pristigle ponude za matrijale od najstarijeg datuma');

        $this->assertSame('search_offers', $route['type']);
        $this->assertSame('materijal', $route['filters']['tip']);
        $this->assertSame('pristigle', $route['filters']['status']);
        $this->assertSame('asc', $route['filters']['sort']);
        $this->assertFalse($route['refine']);
    }

    public function test_filters_partner_project_and_approved_status(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('daj mi odobrene ponude partnera Cement za projekat Fenix');

        $this->assertSame('search_offers', $route['type']);
        $this->assertSame('odobrene', $route['filters']['status']);
        $this->assertSame('cement', $route['filters']['partner']);
        $this->assertSame('fenix', $route['filters']['projekat']);
    }

    public function test_filters_date_range_and_category(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('pretraži ponude za betonske od 1.1.2025 do 31.3.2025');

        $this->assertSame('search_offers', $route['type']);
        $this->assertSame('betonske', $route['filters']['kategorija']);
        $this->assertSame('2025-01-01', $route['filters']['date_from']);
        $this->assertSame('2025-03-31', $route['filters']['date_to']);
    }

    public function test_refine_only_approved(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('samo odobrene');

        $this->assertSame('search_offers', $route['type']);
        $this->assertTrue($route['refine']);
        $this->assertSame('odobrene', $route['filters']['status']);
    }

    public function test_reset_filters(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('poništi filtere');

        $this->assertSame('reset_filters', $route['type']);
    }

    public function test_reads_latest_arrived_material_offer(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('pročitaj mi poslednju pristiglu ponudu za materijal');

        $this->assertSame('read_offer', $route['type']);
        $this->assertSame(1, $route['index']);
        $this->assertSame('materijal', $route['filters']['tip']);
        $this->assertSame('pristigle', $route['filters']['status']);
        $this->assertSame('desc', $route['filters']['sort']);
        $this->assertTrue($route['refresh']);
    }

    public function test_opens_all_offers_as_systematic_read(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('otvori sve ponude');

        $this->assertSame('review_offers', $route['type']);
        $this->assertSame('neobradjene', $route['filters']['status']);
    }

    public function test_open_all_arrived_still_uses_unprocessed(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('otvori sve pristigle ponude');

        $this->assertSame('review_offers', $route['type']);
        $this->assertSame('neobradjene', $route['filters']['status']);
    }

    public function test_reads_first_offer(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('procitaj mi prvu ponudu obicno je pdf');

        $this->assertSame('read_offer', $route['type']);
        $this->assertSame(1, $route['index']);
    }

    public function test_reads_project_offers_systematically(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('pročitaj mi ponude za projekat Fenix');

        $this->assertSame('review_offers', $route['type']);
        $this->assertSame('fenix', $route['filters']['projekat']);
        $this->assertNull($route['index']);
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

    public function test_approves_current_offer(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('odobri ovu ponudu');

        $this->assertSame('decide_offer', $route['type']);
        $this->assertSame('approve', $route['decision']);
    }

    public function test_rejects_with_spoken_comment(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('odbij komentar previsoka cena');

        $this->assertSame('decide_offer', $route['type']);
        $this->assertSame('reject', $route['decision']);
        $this->assertSame('previsoka cena', $route['comment']);
    }

    public function test_withdraws_with_comment(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('odustani komentar nema kapaciteta');

        $this->assertSame('decide_offer', $route['type']);
        $this->assertSame('withdraw', $route['decision']);
        $this->assertSame('nema kapaciteta', $route['comment']);
    }

    public function test_starts_approval_guide(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('vodi me kroz odobrenje ponuda');

        $this->assertSame('start_approval', $route['type']);
    }

    public function test_listing_approved_offers_is_search_not_decision(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('daj mi odobrene ponude');

        $this->assertSame('search_offers', $route['type']);
    }

    public function test_asks_offer_price(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('koja je cena ponude');

        $this->assertSame('ask_offer_price', $route['type']);
    }

    public function test_asks_currency_dinar_or_euro(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('da li je dinar ili evro');

        $this->assertSame('ask_offer_price', $route['type']);
    }

    public function test_read_price_is_not_full_pdf_read(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('pročitaj mi cenu');

        $this->assertSame('ask_offer_price', $route['type']);
    }

    public function test_reject_with_cena_in_comment_is_still_decision(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('odbij komentar previsoka cena');

        $this->assertSame('decide_offer', $route['type']);
        $this->assertSame('reject', $route['decision']);
    }

    public function test_asks_who_is_bidder(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('ko je ponuđač');

        $this->assertSame('ask_offer_partner', $route['type']);
    }

    public function test_asks_offer_category(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('koja je kategorija ponude');

        $this->assertSame('ask_offer_category', $route['type']);
    }

    public function test_listing_by_category_is_still_search(): void
    {
        $router = new DirectorVoiceIntentRouter();
        $route = $router->classify('daj mi ponude kategorija betonske');

        $this->assertSame('search_offers', $route['type']);
    }
}
