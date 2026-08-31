<?php

namespace Tests\Unit\Dinamika;

use App\Services\Dinamika\DinamikaPlanLinkFromPreviousVersion;
use PHPUnit\Framework\TestCase;

class DinamikaPlanLinkFromPreviousVersionTest extends TestCase
{
    public function test_norm_code_strips_trailing_dots_and_case(): void
    {
        $this->assertSame('1.1.0', DinamikaPlanLinkFromPreviousVersion::normCode('1.1.0.'));
        $this->assertSame('1.1.0', DinamikaPlanLinkFromPreviousVersion::normCode(' 1.1.0 '));
        $this->assertSame('abc', DinamikaPlanLinkFromPreviousVersion::normCode('ABC'));
        $this->assertSame('', DinamikaPlanLinkFromPreviousVersion::normCode('   '));
    }

    public function test_norm_text_collapses_whitespace(): void
    {
        $this->assertSame('geodetski radovi', DinamikaPlanLinkFromPreviousVersion::normText("  Geodetski   radovi\n"));
        $this->assertSame('', DinamikaPlanLinkFromPreviousVersion::normText(null));
    }

    public function test_category_key_requires_grupa(): void
    {
        $this->assertSame('', DinamikaPlanLinkFromPreviousVersion::categoryKeyFromIds(null, 2, 3, 4));
        $this->assertSame('', DinamikaPlanLinkFromPreviousVersion::categoryKeyFromIds(0, 2, 3, null));
        $this->assertSame('k:10|20|30|0', DinamikaPlanLinkFromPreviousVersion::categoryKeyFromIds(10, 20, 30, null));
        $this->assertSame('k:10|20|30|40', DinamikaPlanLinkFromPreviousVersion::categoryKeyFromIds(10, 20, 30, 40));
        $this->assertSame('k:10|0|0|0', DinamikaPlanLinkFromPreviousVersion::categoryKeyFromIds(10, null, null, null));
    }

    public function test_code_prefixes_keep_category_level(): void
    {
        $this->assertSame(['1.1.0.15', '1.1.0'], DinamikaPlanLinkFromPreviousVersion::codePrefixes('1.1.0.15.'));
        $this->assertSame(['1.1.0'], DinamikaPlanLinkFromPreviousVersion::codePrefixes('1.1.0.'));
        $this->assertSame(['1.0.0'], DinamikaPlanLinkFromPreviousVersion::codePrefixes('1.0.0.'));
        $this->assertSame([], DinamikaPlanLinkFromPreviousVersion::codePrefixes('  '));
    }

    public function test_leaf_kind_is_vrsta_when_present_else_grupa(): void
    {
        $this->assertSame('vrsta', DinamikaPlanLinkFromPreviousVersion::leafKind(10, 20));
        $this->assertSame('grupa', DinamikaPlanLinkFromPreviousVersion::leafKind(10, null));
        $this->assertSame('', DinamikaPlanLinkFromPreviousVersion::leafKind(null, null));
    }
}
