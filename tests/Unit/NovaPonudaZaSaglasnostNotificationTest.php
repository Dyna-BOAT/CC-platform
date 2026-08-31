<?php

namespace Tests\Unit;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\Project;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\NovaPonudaZaSaglasnostNotification;
use App\Support\IncomingPonudaDokumentNotify;
use Tests\TestCase;

class NovaPonudaZaSaglasnostNotificationTest extends TestCase
{
    public function test_notification_links_directly_to_document_annotation(): void
    {
        $document = new PonudaDokument([
            'tender_id' => 17,
            'filename' => 'Ponuda ravni krov.pdf',
            'poslovni_partner_name' => 'Primer partner',
        ]);
        $document->id = 42;

        $payload = NovaPonudaZaSaglasnostNotification::forDocument($document)
            ->toDatabase(new User);

        $this->assertSame('Nova ponuda — Anotiraj dokument', $payload['title']);
        $this->assertSame('Anotiraj dokument', $payload['action_label']);
        $this->assertStringContainsString('/saglasnosti-na-ponude', $payload['url']);
        $this->assertStringContainsString('anotiraj_dokument=42', $payload['url']);
    }

    public function test_notifies_for_projects_including_finished_not_tenders(): void
    {
        $tenderOnly = new PonudaDokument(['tender_id' => 9]);
        $tenderOnly->setRelation('ponuda', null);
        $tender = new Tender(['name' => 'Tender X']);
        $tender->setRelation('project', null);
        $tenderOnly->setRelation('tender', $tender);
        $this->assertFalse(IncomingPonudaDokumentNotify::shouldNotify($tenderOnly));

        $project = new Project(['name' => 'Objekat', 'status' => 'aktivan']);
        $lista = new ListaPonuda(['project_id' => 3]);
        $lista->setRelation('project', $project);
        $onProject = new PonudaDokument(['tender_id' => 9, 'lista_ponuda_id' => 3]);
        $onProject->setRelation('ponuda', $lista);
        $onProject->setRelation('tender', $tender);
        $this->assertTrue(IncomingPonudaDokumentNotify::shouldNotify($onProject));

        $finished = new Project(['name' => 'Gotov', 'status' => 'zavrsen']);
        $listaFinished = new ListaPonuda(['project_id' => 4]);
        $listaFinished->setRelation('project', $finished);
        $onFinished = new PonudaDokument(['tender_id' => 10, 'lista_ponuda_id' => 4]);
        $onFinished->setRelation('ponuda', $listaFinished);
        $onFinished->setRelation('tender', $tender);
        $this->assertTrue(IncomingPonudaDokumentNotify::shouldNotify($onFinished));
    }
}
