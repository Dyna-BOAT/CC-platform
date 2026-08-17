<?php

namespace Tests\Unit\Ai;

use App\Services\AI\Chat\ProjectRagRetriever;
use Tests\TestCase;

class ProjectRagRetrieverIntentTest extends TestCase
{
    public function test_drive_documents_question_is_project_drive_intent(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'project_drive',
            $retriever->detectIntent('iz dokumenata sa driva projekta')
        );
        $this->assertSame(
            'project_drive',
            $retriever->detectIntent('Koji ugovori podizvođača imamo u 1.04 Ugovori?')
        );
        $this->assertSame(
            'project_drive',
            $retriever->detectIntent('skenirani ugovori iz foldera Podizvođači')
        );
    }

    public function test_legal_question_stays_legal(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'legal',
            $retriever->detectIntent('Šta kaže zakon o planiranju i izgradnji o ugovornim obavezama?')
        );
    }

    public function test_normativi_question_uses_normativi_intent(): void
    {
        $retriever = app(ProjectRagRetriever::class);

        $this->assertSame(
            'normativi',
            $retriever->detectIntent('Šta ima od normativa za ravan krov?')
        );
        $this->assertSame(
            'normativi',
            $retriever->detectIntent('Pronađi građevinske norme rada za zidanje')
        );
    }
}
