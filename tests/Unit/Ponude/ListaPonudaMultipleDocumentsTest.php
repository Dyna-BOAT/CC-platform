<?php

namespace Tests\Unit\Ponude;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use Tests\TestCase;

class ListaPonudaMultipleDocumentsTest extends TestCase
{
    public function test_all_documents_rejected_requires_every_file(): void
    {
        $lista = new ListaPonuda(['id' => 10]);
        $first = new PonudaDokument(['odbijena_google_file_id' => 'drive-1']);
        $first->id = 1;
        $second = new PonudaDokument(['filename' => 'druga.pdf']);
        $second->id = 2;
        $lista->setRelation('documents', collect([$first, $second]));

        $this->assertFalse($lista->allDocumentsRejected());
        $this->assertTrue($lista->allDocumentsRejected(2));
        $this->assertTrue($first->hasOdbijena());
        $this->assertFalse($second->hasOdbijena());
    }

    public function test_single_rejected_document_marks_whole_offer(): void
    {
        $lista = new ListaPonuda(['id' => 11]);
        $only = new PonudaDokument(['filename' => 'jedna.pdf']);
        $only->id = 5;
        $lista->setRelation('documents', collect([$only]));

        $this->assertTrue($lista->allDocumentsRejected(5));
        $this->assertFalse($lista->allDocumentsRejected());
    }

    public function test_consent_helpers_are_per_document(): void
    {
        $withConsent = new PonudaDokument([
            'filename' => 'a.pdf',
            'saglasnost_google_file_id' => 's1',
        ]);
        $withoutConsent = new PonudaDokument(['filename' => 'b.pdf']);

        $this->assertTrue($withConsent->hasSaglasnost());
        $this->assertFalse($withoutConsent->hasSaglasnost());
        $this->assertFalse($withConsent->hasRevizija());
    }
}
