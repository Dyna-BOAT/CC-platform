<?php

namespace Tests\Unit\DirectorVoice;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\ListaPonuda;
use App\Models\ListaPonudaMaterijal;
use App\Models\Project;
use App\Services\DirectorVoice\OfferFactsSpeech;
use PHPUnit\Framework\TestCase;

class OfferFactsSpeechTest extends TestCase
{
    public function test_summarize_reads_price_partner_category_and_product(): void
    {
        $ponuda = new ListaPonuda([
            'naziv_ponudjaca' => 'Cement Plus',
            'vrednost_radova' => 12500.5,
            'valuta_placanja' => 'EUR',
            'materijal' => true,
            'grupa_radova' => 'Betonski radovi',
        ]);
        $ponuda->setRelation('poslovniPartner', null);
        $ponuda->setRelation('project', new Project(['name' => 'Gosper']));
        $ponuda->setRelation('grupaRadova', new GrupaRadova(['naziv' => 'Grubi radovi']));
        $ponuda->setRelation('grupeRadova', collect());
        $ponuda->setRelation('vrstaRadova', collect([
            new VrstaRadova(['naziv' => 'Betoniranje']),
        ]));
        $ponuda->setRelation('pozicijaRadova', collect());
        $ponuda->setRelation('materijali', collect([
            new ListaPonudaMaterijal(['naziv' => 'Cement 42,5']),
        ]));

        $summary = (new OfferFactsSpeech())->summarize($ponuda);

        $this->assertStringContainsString('Partner Cement Plus', $summary['speak']);
        $this->assertStringContainsString('Cena dvanaest hiljada petsto evra i pedeset centi', $summary['speak']);
        $this->assertStringContainsString('Cena 12.500,50 evra', $summary['answer']);
        $this->assertStringContainsString('Ponuda je za materijal, na projektu Gosper', $summary['speak']);
        $this->assertStringContainsString('Kategorija: Betonski radovi, Grubi radovi, Betoniranje', $summary['speak']);
        $this->assertStringContainsString('Konkretan proizvod: Cement 42,5', $summary['speak']);
    }

    public function test_product_falls_back_to_pdf_label(): void
    {
        $ponuda = new ListaPonuda([
            'naziv_ponudjaca' => 'Partner',
            'materijal' => true,
        ]);
        $this->stubEmptyRelations($ponuda);

        $summary = (new OfferFactsSpeech())->summarize(
            $ponuda,
            "Ponuda\nProizvod: Armatura B500B\nCena 1.200"
        );

        $this->assertStringContainsString('Konkretan proizvod: Armatura B500B', $summary['speak']);
    }

    public function test_missing_facts_are_said_explicitly(): void
    {
        $ponuda = new ListaPonuda(['materijal' => true]);
        $this->stubEmptyRelations($ponuda);

        $summary = (new OfferFactsSpeech())->summarize($ponuda);

        $this->assertStringContainsString('Partner nepoznat ponuđač', $summary['speak']);
        $this->assertStringContainsString('Cena nije uneta na listi', $summary['speak']);
        $this->assertStringContainsString('Kategorija nije navedena', $summary['speak']);
        $this->assertStringContainsString('Konkretan proizvod nije naveden', $summary['speak']);
    }

    private function stubEmptyRelations(ListaPonuda $ponuda): void
    {
        $ponuda->setRelation('poslovniPartner', null);
        $ponuda->setRelation('project', null);
        $ponuda->setRelation('grupaRadova', null);
        $ponuda->setRelation('grupeRadova', collect());
        $ponuda->setRelation('vrstaRadova', collect());
        $ponuda->setRelation('pozicijaRadova', collect());
        $ponuda->setRelation('materijali', collect());
    }
}
