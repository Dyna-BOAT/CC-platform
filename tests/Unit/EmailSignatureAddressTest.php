<?php

namespace Tests\Unit;

use App\Models\EmailSignatureTemplate;
use App\Models\User;
use App\Services\EmailSignatureRenderer;
use Tests\TestCase;

class EmailSignatureAddressTest extends TestCase
{
    public function test_adresa_sa_naloga_zamenjuje_adresu_sablona(): void
    {
        $user = new User([
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'signature_address' => "Ilica 1\n10000 Zagreb",
        ]);
        $template = new EmailSignatureTemplate([
            'company_name' => 'STRUCTURA CONCEPT doo',
            'company_address' => 'Južni bulevar 84, 11000 Belgrade',
            'company_website' => 'www.structuraconcept.com',
        ]);

        $html = (new EmailSignatureRenderer)->renderHtml($user, $template);
        $plain = (new EmailSignatureRenderer)->renderPlain($user, $template);

        $this->assertStringContainsString('Ilica 1', $html);
        $this->assertStringContainsString('10000 Zagreb', $html);
        $this->assertStringNotContainsString('Južni bulevar', $html);
        $this->assertStringContainsString('Ilica 1', $plain);
        $this->assertStringNotContainsString('Južni bulevar', $plain);
    }

    public function test_prazna_adresa_naloga_ostavlja_adresu_sablona(): void
    {
        $user = new User([
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'signature_address' => '   ',
        ]);
        $template = new EmailSignatureTemplate([
            'company_name' => 'STRUCTURA CONCEPT doo',
            'company_address' => 'Južni bulevar 84, 11000 Belgrade',
            'company_website' => 'www.structuraconcept.com',
        ]);

        $html = (new EmailSignatureRenderer)->renderHtml($user, $template);

        $this->assertStringContainsString('Južni bulevar 84, 11000 Belgrade', $html);
    }
}
