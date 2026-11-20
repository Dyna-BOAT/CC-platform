<?php

namespace Tests\Unit;

use App\Support\UpitTenderDocumentationAccess;
use App\Support\WorksSiteRoles;
use Tests\TestCase;

class UpitTenderDocumentationAccessTest extends TestCase
{
    public function test_koordinator_radova_nema_pristup_ni_u_timu(): void
    {
        $this->assertFalse(UpitTenderDocumentationAccess::grantsOnSend(true, false, true));
        $this->assertFalse(UpitTenderDocumentationAccess::grantsOnSend(true, true, true));
    }

    public function test_van_tima_ima_pristup_samo_rukovodilac(): void
    {
        $this->assertFalse(UpitTenderDocumentationAccess::grantsOnSend(false, false, false));
        $this->assertTrue(UpitTenderDocumentationAccess::grantsOnSend(false, true, false));
    }

    public function test_clan_tima_ima_pristup(): void
    {
        $this->assertTrue(UpitTenderDocumentationAccess::grantsOnSend(true, false, false));
    }

    public function test_oznaka_za_izvodjenje_prepoznaje_putanju_ili_file_id(): void
    {
        $index = [
            'paths' => ['Tenderi/BIMAL/Predmer/arhitektura.xlsx' => true],
            'ids' => ['drive-1' => true],
        ];

        $this->assertTrue(WorksSiteRoles::isMarked('Tenderi/BIMAL/Predmer/arhitektura.xlsx', null, $index));
        $this->assertTrue(WorksSiteRoles::isMarked('drugi/folder/fajl.pdf', 'drive-1', $index));
        $this->assertFalse(WorksSiteRoles::isMarked('Tenderi/BIMAL/ostalo.pdf', 'drive-2', $index));
    }
}
