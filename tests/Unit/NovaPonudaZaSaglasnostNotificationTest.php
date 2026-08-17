<?php

namespace Tests\Unit;

use App\Models\PonudaDokument;
use App\Models\User;
use App\Notifications\NovaPonudaZaSaglasnostNotification;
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
}
