<?php

namespace Tests\Unit;

use App\Services\Ponude\AppSentMailCatalog;
use PHPUnit\Framework\TestCase;

class AppSentMailCatalogTest extends TestCase
{
    public function test_kratak_predmet_se_ne_vezuje_za_ceo_inbox(): void
    {
        $this->assertFalse(AppSentMailCatalog::canMatch('Re: Ok'));
        $this->assertTrue(AppSentMailCatalog::canMatch('Re: Upit za ponudu'));
    }

    public function test_skida_odgovor_iz_predmeta(): void
    {
        $this->assertSame(
            'upit — dinamika',
            AppSentMailCatalog::normalize('Re: Odg: Upit — dinamika')
        );
    }

    public function test_upit_pise_partnera_i_projekat(): void
    {
        $this->assertSame(
            'upit „Predmer elektro” za Gradnja d.o.o., Hotel',
            AppSentMailCatalog::upitAbout('Predmer elektro', 'Gradnja d.o.o.', 'Hotel')
        );
    }

    public function test_komunikacija_pise_listu_i_projekat(): void
    {
        $this->assertSame(
            'RFI „Upit — dinamika” u komunikaciji projekta Hotel',
            AppSentMailCatalog::komunikacijaAbout('RFI', 'Upit — dinamika', 'Hotel')
        );
    }
}
