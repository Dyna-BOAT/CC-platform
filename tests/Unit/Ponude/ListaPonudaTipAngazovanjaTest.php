<?php

namespace Tests\Unit\Ponude;

use App\Models\ListaPonuda;
use PHPUnit\Framework\TestCase;

class ListaPonudaTipAngazovanjaTest extends TestCase
{
    public function test_tip_priority_and_labels(): void
    {
        $rim = new ListaPonuda(['radimaterijal' => true, 'materijal' => true, 'rad' => false]);
        $materijal = new ListaPonuda(['radimaterijal' => false, 'materijal' => true, 'rad' => false]);
        $rad = new ListaPonuda(['radimaterijal' => false, 'materijal' => false, 'rad' => true]);
        $unset = new ListaPonuda(['radimaterijal' => false, 'materijal' => false, 'rad' => false]);

        $this->assertSame('radimaterijal', $rim->tipAngazovanja());
        $this->assertSame('Rad i materijal', $rim->tipAngazovanjaLabel());

        $this->assertSame('materijal', $materijal->tipAngazovanja());
        $this->assertSame('Materijal', $materijal->tipAngazovanjaLabel());

        $this->assertSame('rad', $rad->tipAngazovanja());
        $this->assertSame('Rad', $rad->tipAngazovanjaLabel());

        $this->assertSame('rad', $unset->tipAngazovanja());
        $this->assertSame('Rad', $unset->tipAngazovanjaLabel());
    }

    public function test_options_match_search_filter_values(): void
    {
        $this->assertSame([
            'materijal' => 'Materijal',
            'radimaterijal' => 'Rad i materijal',
            'rad' => 'Rad',
        ], ListaPonuda::tipAngazovanjaOptions());
    }
}
