<?php

namespace Tests\Unit\Project;

use App\Models\KontaktOsoba;
use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Services\Project\PodizvodjacKontaktDirectoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PodizvodjacKontaktDirectoryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite not available');
        }

        parent::setUp();
    }

    public function test_lists_assigned_subcontractor_contacts_for_project(): void
    {
        $project = Project::create([
            'name' => 'Imenik projekat',
            'email' => 'imenik-projekat@test.rs',
            'password' => 'secret',
            'investitor' => 'Investitor',
        ]);
        $otherProject = Project::create([
            'name' => 'Drugi projekat',
            'email' => 'imenik-drugi@test.rs',
            'password' => 'secret',
            'investitor' => 'Investitor',
        ]);

        $partner = PoslovniPartner::create([
            'naziv' => 'Gradnja DOO',
            'email' => 'office@gradnja.rs',
        ]);
        $otherPartner = PoslovniPartner::create([
            'naziv' => 'Druga firma',
            'email' => 'office@druga.rs',
        ]);

        KontaktOsoba::create([
            'partner_id' => $partner->id,
            'ime' => 'Petar',
            'prezime' => 'Petrović',
            'email' => 'petar@gradnja.rs',
            'telefon' => '011123',
            'pozicija' => 'Direktor',
        ]);

        PlanUgovaranja::create([
            'project_id' => $project->id,
            'user_id' => '1',
            'parent_id' => '0',
            'grupa_radova_id' => '0',
            'poslovni_partner_id' => $partner->id,
        ]);
        PlanUgovaranja::create([
            'project_id' => $otherProject->id,
            'user_id' => '1',
            'parent_id' => '0',
            'grupa_radova_id' => '0',
            'poslovni_partner_id' => $otherPartner->id,
        ]);

        $partners = (new PodizvodjacKontaktDirectoryService)->forProject($project);

        $this->assertCount(1, $partners);
        $this->assertSame('Gradnja DOO', $partners->first()->naziv);
        $this->assertCount(1, $partners->first()->kontakti);
        $this->assertSame('Petar Petrović', $partners->first()->kontakti->first()->punoIme());
    }
}
