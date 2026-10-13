<?php

namespace Tests\Unit;

use App\Models\Tender;
use App\Support\TenderSektori;
use Tests\TestCase;

class TenderSektoriTest extends TestCase
{
    public function test_gradjevina_postaje_izvodjenje_a_opsti_i_pravni_ulaze_u_listu(): void
    {
        $this->assertContains('Izvođenje', Tender::SEKTORI);
        $this->assertContains('Opšti i pravni', Tender::SEKTORI);
        $this->assertNotContains('Opšti', Tender::SEKTORI);
        $this->assertNotContains('Pravni', Tender::SEKTORI);
        $this->assertNotContains('Gradjevina', Tender::SEKTORI);

        $this->assertSame(
            ['Izvođenje', 'Opšti i pravni'],
            TenderSektori::sanitizeList(['Gradjevina', 'Građevina', 'Opsti', 'Pravni', 'Opšti', 'nema'])
        );
        $this->assertTrue(TenderSektori::isConcreteUserSektor('GRADJEVINA'));
        $this->assertSame('Izvođenje', TenderSektori::canonical('GRADJEVINA'));
    }
}
