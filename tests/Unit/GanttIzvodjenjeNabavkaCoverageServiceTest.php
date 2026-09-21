<?php

namespace Tests\Unit;

use App\Models\DinamikaIzvodjenja;
use App\Models\ListaPonuda;
use App\Models\PlanNabavka;
use App\Services\Predmer\GanttIzvodjenjeNabavkaCoverageService;
use PHPUnit\Framework\TestCase;

class GanttIzvodjenjeNabavkaCoverageServiceTest extends TestCase
{
    public function test_izvodjenje_ugovoreno_only_when_rad_or_radimaterijal(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $this->assertTrue($svc->izvodjenjeUgovoreno(['rad']));
        $this->assertTrue($svc->izvodjenjeUgovoreno(['radimaterijal']));
        $this->assertTrue($svc->izvodjenjeUgovoreno(['materijal', 'rad']));
        $this->assertFalse($svc->izvodjenjeUgovoreno(['materijal']));
        $this->assertFalse($svc->izvodjenjeUgovoreno([]));
    }

    public function test_akcizacioni_trosak_excluded_from_missing_izvodjenje_list(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $this->assertTrue($svc->countsAsMissingIzvodjenjeContract(false, false));
        $this->assertFalse($svc->countsAsMissingIzvodjenjeContract(true, false));
        $this->assertFalse($svc->countsAsMissingIzvodjenjeContract(false, true));
        $this->assertFalse($svc->countsAsMissingIzvodjenjeContract(true, true));

        $flagged = new DinamikaIzvodjenja(['akcizacioni_trosak' => true]);
        $plain = new DinamikaIzvodjenja(['akcizacioni_trosak' => false]);
        $this->assertTrue($svc->isAkcizacioniTrosak($flagged));
        $this->assertFalse($svc->isAkcizacioniTrosak($plain));
    }

    public function test_normalize_tip(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $this->assertSame('rad', $svc->normalizeTip('RAD'));
        $this->assertSame('materijal', $svc->normalizeTip(' materijal '));
        $this->assertSame('radimaterijal', $svc->normalizeTip('radimaterijal'));
        $this->assertNull($svc->normalizeTip('ostalo'));
        $this->assertNull($svc->normalizeTip(null));
    }

    public function test_lista_tip_from_offer_flags(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $rim = new ListaPonuda(['radimaterijal' => true, 'rad' => false, 'materijal' => false]);
        $both = new ListaPonuda(['radimaterijal' => false, 'rad' => true, 'materijal' => true]);
        $rad = new ListaPonuda(['radimaterijal' => false, 'rad' => true, 'materijal' => false]);
        $mat = new ListaPonuda(['radimaterijal' => false, 'rad' => false, 'materijal' => true]);
        $none = new ListaPonuda(['radimaterijal' => false, 'rad' => false, 'materijal' => false]);

        $this->assertSame('radimaterijal', $svc->listaTip($rim));
        $this->assertSame('radimaterijal', $svc->listaTip($both));
        $this->assertSame('rad', $svc->listaTip($rad));
        $this->assertSame('materijal', $svc->listaTip($mat));
        $this->assertNull($svc->listaTip($none));
        $this->assertNull($svc->listaTip(null));
    }

    public function test_nabavka_ugovoreno_partner_or_status_not_planirano(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $withPartner = new PlanNabavka(['poslovni_partner_id' => 12, 'status' => 'Planirano']);
        $poruceno = new PlanNabavka(['poslovni_partner_id' => null, 'status' => 'Poruceno']);
        $podizvodjac = new PlanNabavka(['poslovni_partner_id' => null, 'status' => 'Podizvodjac ugovoreno']);
        $planirano = new PlanNabavka(['poslovni_partner_id' => null, 'status' => 'Planirano']);
        $nijeJos = new PlanNabavka(['poslovni_partner_id' => null, 'status' => 'Nije još ubacena na plan ugovaranja']);
        $orderedFlag = new PlanNabavka(['poslovni_partner_id' => null, 'status' => 'Planirano', 'poruceno' => 1]);

        $this->assertTrue($svc->nabavkaIsUgovoreno($withPartner));
        $this->assertTrue($svc->nabavkaIsUgovoreno($poruceno));
        $this->assertTrue($svc->nabavkaIsUgovoreno($podizvodjac));
        $this->assertTrue($svc->nabavkaIsUgovoreno($orderedFlag));
        $this->assertFalse($svc->nabavkaIsUgovoreno($planirano));
        $this->assertFalse($svc->nabavkaIsUgovoreno($nijeJos));
    }

    public function test_predmer_veza_only_when_dinamika_linked_to_predmer(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $without = new DinamikaIzvodjenja([
            'sifra' => 'A-1',
            'opis_radova' => 'Beton',
        ]);
        $withPoz = new DinamikaIzvodjenja([
            'sifra' => '7.1',
            'pozicija_predmera' => '12',
            'predmer_source_sheet' => 'Keramika',
        ]);
        $draftOnly = new DinamikaIzvodjenja([
            'predmer_prepare_draft_id' => 9,
        ]);

        $this->assertNull($svc->predmerVezaLabel($without));
        $this->assertSame('Predmer: POZ 12 · šifra 7.1 · list Keramika', $svc->predmerVezaLabel($withPoz));
        $this->assertSame('Predmer (draft #9)', $svc->predmerVezaLabel($draftOnly));
    }

    public function test_public_gap_when_predmer_missing_or_unlinked(): void
    {
        $svc = new GanttIzvodjenjeNabavkaCoverageService;

        $this->assertTrue($svc->isPublicGap(false, 0, 1, 0));
        $this->assertTrue($svc->isPublicGap(true, 3, 1, 0));
        $this->assertTrue($svc->isPublicGap(true, 0, 0, 0));
        $this->assertTrue($svc->isPublicGap(true, 0, 2, 4));
        $this->assertFalse($svc->isPublicGap(true, 0, 1, 0));
    }
}
