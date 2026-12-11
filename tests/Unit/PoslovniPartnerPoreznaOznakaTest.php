<?php

namespace Tests\Unit;

use App\Models\PoslovniPartner;
use PHPUnit\Framework\TestCase;

class PoslovniPartnerPoreznaOznakaTest extends TestCase
{
    public function test_hrvatska_koristi_oib(): void
    {
        $this->assertSame('OIB', PoslovniPartner::poreznaOznaka('Hrvatska'));
        $this->assertSame('OIB', PoslovniPartner::poreznaOznaka('Republika Hrvatska'));
        $this->assertSame('OIB', PoslovniPartner::poreznaOznaka('Croatia'));
    }

    public function test_ostale_drzave_koriste_pib(): void
    {
        $this->assertSame('PIB', PoslovniPartner::poreznaOznaka('Srbija'));
        $this->assertSame('PIB', PoslovniPartner::poreznaOznaka(null));
        $this->assertSame('PIB', PoslovniPartner::poreznaOznaka(''));
    }
}
