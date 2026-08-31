<?php

namespace Tests\Unit\Kategorije;

use App\Services\Kategorije\KategorijaNextSifraService;
use PHPUnit\Framework\TestCase;

class KategorijaNextSifraServiceTest extends TestCase
{
    public function test_grupa_uses_first_gap(): void
    {
        $s = new KategorijaNextSifraService;
        $this->assertSame('1.0.0.', $s->nextFromUsedSifre('grupa', []));
        $this->assertSame('3.0.0.', $s->nextFromUsedSifre('grupa', ['1.0.0.', '2.0.0.']));
        $this->assertSame('2.0.0.', $s->nextFromUsedSifre('grupa', ['1.0.0.', '3.0.0.']));
    }

    public function test_vrsta_under_grupa(): void
    {
        $s = new KategorijaNextSifraService;
        $this->assertSame(
            '3.1.0.',
            $s->nextFromUsedSifre('vrsta', [], '3.0.0.')
        );
        $this->assertSame(
            '3.3.0.',
            $s->nextFromUsedSifre('vrsta', ['3.1.0.', '3.2.0.'], '3.0.0.')
        );
        $this->assertSame(
            '3.2.0.',
            $s->nextFromUsedSifre('vrsta', ['3.1.0.', '3.3.0.'], '3.0.0.')
        );
    }

    public function test_pozicija_and_podpozicija(): void
    {
        $s = new KategorijaNextSifraService;
        $this->assertSame(
            '3.1.1.',
            $s->nextFromUsedSifre('pozicija', [], '3.1.0.')
        );
        $this->assertSame(
            '3.1.2.1',
            $s->nextFromUsedSifre('podpozicija', [], '3.1.2.')
        );
        $this->assertSame(
            '3.1.2.2',
            $s->nextFromUsedSifre('podpozicija', ['3.1.2.1'], '3.1.2.')
        );
    }

    public function test_first_available_index_skips_zero_and_gaps(): void
    {
        $s = new KategorijaNextSifraService;
        $this->assertSame(1, $s->firstAvailableIndex([]));
        $this->assertSame(4, $s->firstAvailableIndex([1, 2, 3]));
        $this->assertSame(2, $s->firstAvailableIndex([1, 3, 4]));
    }
}
