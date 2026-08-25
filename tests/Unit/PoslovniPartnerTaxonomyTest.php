<?php

namespace Tests\Unit;

use App\Support\PoslovniPartnerTaxonomy;
use Tests\TestCase;

class PoslovniPartnerTaxonomyTest extends TestCase
{
    public function test_tip_partnera_options_count_and_serbian_labels(): void
    {
        $options = PoslovniPartnerTaxonomy::tipPartneraOptions();

        $this->assertCount(7, $options);
        $this->assertSame('Građevinski radovi', $options['gradjevinski_radovi']);
        $this->assertSame('Investitorska kompanija', $options['investitorska_kompanija']);
        $this->assertSame('Ostalo', $options['ostalo']);
    }

    public function test_delatnost_options_count(): void
    {
        $options = PoslovniPartnerTaxonomy::delatnostOptions();

        $this->assertCount(38, $options);
        $this->assertArrayHasKey('elektro_infrastruktura', $options);
        $this->assertArrayHasKey('hidroizolaterski_radovi', $options);
    }

    public function test_normalize_list_accepts_string_json_and_array(): void
    {
        $this->assertSame([], PoslovniPartnerTaxonomy::normalizeList(null));
        $this->assertSame([], PoslovniPartnerTaxonomy::normalizeList(''));
        $this->assertSame(['a'], PoslovniPartnerTaxonomy::normalizeList('a'));
        $this->assertSame(['a', 'b'], PoslovniPartnerTaxonomy::normalizeList(['a', 'b', 'a', '']));
        $this->assertSame(['a', 'b'], PoslovniPartnerTaxonomy::normalizeList('["a","b"]'));
    }

    public function test_labels_for_multi_values(): void
    {
        $this->assertSame('—', PoslovniPartnerTaxonomy::tipPartneraLabels(null));
        $this->assertSame('—', PoslovniPartnerTaxonomy::delatnostLabels([]));

        $this->assertSame(
            'Građevinski radovi, Ostalo',
            PoslovniPartnerTaxonomy::tipPartneraLabels(['gradjevinski_radovi', 'ostalo'])
        );

        $this->assertStringContainsString(
            'Elektro infrastruktura',
            PoslovniPartnerTaxonomy::delatnostLabels(['elektro_infrastruktura'])
        );
    }

    public function test_default_tip_partnera_for_delatnost(): void
    {
        $this->assertSame(
            'sistemi_oprema_i_uredjaji',
            PoslovniPartnerTaxonomy::defaultTipPartneraForDelatnost('elektro_infrastruktura')
        );
        $this->assertNull(PoslovniPartnerTaxonomy::defaultTipPartneraForDelatnost(null));
    }

    public function test_delatnost_keys_matching_term(): void
    {
        $keys = PoslovniPartnerTaxonomy::delatnostKeysMatchingTerm('HVAC');
        $this->assertContains('ventilacija_klimatizacija', $keys);

        $this->assertSame([], PoslovniPartnerTaxonomy::delatnostKeysMatchingTerm(''));
    }

    public function test_valid_keys_match_config(): void
    {
        $this->assertSame(
            array_keys(PoslovniPartnerTaxonomy::tipPartneraOptions()),
            PoslovniPartnerTaxonomy::validTipPartneraKeys()
        );
        $this->assertSame(
            array_keys(PoslovniPartnerTaxonomy::delatnostOptions()),
            PoslovniPartnerTaxonomy::validDelatnostKeys()
        );
    }
}
