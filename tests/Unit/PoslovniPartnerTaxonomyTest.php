<?php

namespace Tests\Unit;

use App\Support\PoslovniPartnerTaxonomy;
use PHPUnit\Framework\TestCase;

class PoslovniPartnerTaxonomyTest extends TestCase
{
    public function test_tip_partnera_options_count(): void
    {
        $this->assertCount(7, PoslovniPartnerTaxonomy::tipPartneraOptions());
    }

    public function test_delatnost_options_count(): void
    {
        $this->assertCount(38, PoslovniPartnerTaxonomy::delatnostOptions());
    }

    public function test_default_tip_partnera_for_hvac_delatnost(): void
    {
        $this->assertSame(
            'sistemi_oprema_i_uredjaji',
            PoslovniPartnerTaxonomy::defaultTipPartneraForDelatnost('ventilacija_klimatizacija')
        );
    }

    public function test_delatnosti_for_tip_partnera_filters_correctly(): void
    {
        $filtered = PoslovniPartnerTaxonomy::delatnostiForTipPartnera('investitorska_kompanija');
        $this->assertArrayHasKey('investitorske_kompanije', $filtered);
        $this->assertCount(1, $filtered);
    }

    public function test_delatnost_keys_matching_term(): void
    {
        $keys = PoslovniPartnerTaxonomy::delatnostKeysMatchingTerm('HVAC');
        $this->assertContains('ventilacija_klimatizacija', $keys);
    }
}
