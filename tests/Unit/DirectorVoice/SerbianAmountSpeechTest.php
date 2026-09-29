<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\DirectorVoice\SerbianAmountSpeech;
use PHPUnit\Framework\TestCase;

class SerbianAmountSpeechTest extends TestCase
{
    public function test_reads_whole_amount_not_digit_by_digit(): void
    {
        $s = new SerbianAmountSpeech;

        $this->assertSame('tristo dvadeset osam', $s->integer(328));
        $this->assertSame(
            'tristo dvadeset osam evra i pedeset centi',
            $s->money(328.50, 'EUR')
        );
        $this->assertSame(
            'dvanaest hiljada petsto evra i pedeset centi',
            $s->money(12500.50, 'EUR')
        );
    }

    public function test_replaces_formatted_amounts_in_text(): void
    {
        $s = new SerbianAmountSpeech;
        $out = $s->replaceAmountsInText('Ukupno 12.500,50 evra.');

        $this->assertStringContainsString('dvanaest hiljada petsto', $out);
        $this->assertStringContainsString('evra', $out);
        $this->assertStringNotContainsString('12.500', $out);
    }

    public function test_offer_value_with_eur_not_digit_by_digit(): void
    {
        $s = new SerbianAmountSpeech;
        $out = $s->replaceAmountsInText('Cena ponude 328.450,00 EUR.');

        $this->assertStringContainsString('tristo dvadeset osam hiljada', $out);
        $this->assertStringContainsString('evra', $out);
        $this->assertStringNotContainsString('328', $out);
        $this->assertSame(
            'tristo dvadeset osam hiljada četiristo pedeset evra',
            $s->money(328450.00, 'EUR')
        );
    }

    public function test_company_name_title_case_not_all_caps(): void
    {
        $s = new SerbianAmountSpeech;

        $this->assertSame('Siemens Ag', $s->companyName('SIEMENS AG'));
        $this->assertSame('Acme doo', $s->companyName('Acme d.o.o.'));
        $spoken = $s->companyName('DRUSTVO ZA PROIZVODNJU I IZGRADNJU PUT-INZENJERING DOO NIS');
        $this->assertStringNotContainsString('d o o', $spoken);
        $this->assertStringContainsString('doo', mb_strtolower($spoken));
        $this->assertNotSame(mb_strtoupper($spoken), $spoken);
    }
}
